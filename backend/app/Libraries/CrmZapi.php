<?php
declare(strict_types=1);
namespace App\Libraries;

use RuntimeException;

final class CrmZapi
{
    public static function keyReady():bool
    {
        return (bool)preg_match('/^[a-fA-F0-9]{64}$/D',(string)env('CRM_ZAPI_ENCRYPTION_KEY',''));
    }
    private static function key():string
    {
        if(!self::keyReady())throw new RuntimeException('Configure a chave CRM_ZAPI_ENCRYPTION_KEY no servidor.');
        return hex2bin((string)env('CRM_ZAPI_ENCRYPTION_KEY'));
    }
    public static function encrypt(array $data):string
    {
        $iv=random_bytes(12);$tag='';
        $cipher=openssl_encrypt(json_encode($data,JSON_THROW_ON_ERROR),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$iv,$tag,'splash-crm-zapi-v1',16);
        if($cipher===false)throw new RuntimeException('Falha na criptografia.');
        return base64_encode($iv.$tag.$cipher);
    }
    public static function decrypt(string $value):array
    {
        $bytes=base64_decode($value,true);
        if($bytes===false||strlen($bytes)<29)throw new RuntimeException('Credenciais inválidas.');
        $clear=openssl_decrypt(substr($bytes,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($bytes,0,12),substr($bytes,12,16),'splash-crm-zapi-v1');
        if($clear===false)throw new RuntimeException('Não foi possível ler as credenciais.');
        return json_decode($clear,true,512,JSON_THROW_ON_ERROR);
    }
    public static function identifier(mixed $value,int $max=128):bool
    {
        return is_string($value)&&strlen($value)<= $max&&preg_match('/^[A-Za-z0-9_.-]+$/D',$value)===1;
    }
    public static function publicBase(string $raw):?string
    {
        $raw=rtrim(trim($raw),'/');
        $p=parse_url($raw);
        if(!$p||($p['scheme']??'')!=='https'||empty($p['host'])||isset($p['user'],$p['pass'])||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment'])||!empty($p['path']))return null;
        if(!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/iD',$p['host'])||strlen($raw)>250)return null;
        return $raw;
    }
    public static function payload(array $data):?array
    {
        if(($data['type']??'')!=='ReceivedCallback'||($data['fromMe']??null)!==false||($data['isGroup']??true)!==false||!empty($data['isStatusReply'])||!empty($data['isNewsletter'])||!empty($data['broadcast']))return null;
        $p=$data['phone']??null;
        if(!is_string($p)||!preg_match('/^[1-9][0-9]{7,14}$/D',$p)||!self::identifier($data['messageId']??null,190))return null;
        $name=$data['senderName']??$data['chatName']??$p;
        if(!is_string($name)||trim($name)==='')$name=$p;
        $type='outro';$text='Mensagem de formato ainda não suportado.';
        if(is_string($data['text']['message']??null)){$type='texto';$text=$data['text']['message'];}
        else foreach(['image'=>'imagem','video'=>'vídeo','audio'=>'áudio','document'=>'documento','sticker'=>'figurinha','location'=>'localização'] as $k=>$label){
            if(isset($data[$k])&&is_array($data[$k])){$type=$k;$text='['.ucfirst($label).'] '.(is_string($data[$k]['caption']??null)?$data[$k]['caption']:'Mídia ainda não disponível nesta versão.');break;}
        }
        return ['telefone'=>$p,'provider_id'=>$data['messageId'],'nome'=>mb_substr(trim($name),0,150),'tipo'=>$type,'texto'=>mb_substr($text,0,12000)];
    }
    public static function rank(string $status):int
    {
        return ['SENT'=>1,'RECEIVED'=>2,'READ'=>3,'PLAYED'=>4][$status]??0;
    }
    public static function rankName(int $rank):string{return [0=>'enviado',1=>'enviado',2=>'entregue',3=>'lido',4=>'lido'][$rank]??'enviado';}
    public static function config($db):?array
    {
        return $db->table('crm_zapi_config')->where('id',1)->get()->getRowArray();
    }
    /** Never logs URL, response body, or tokens. No redirects or caller-controlled endpoint. */
    public static function call(array $row,string $method,string $endpoint,?array $payload=null):array
    {
        $secret=self::decrypt($row['credenciais']);
        $allowed=['status','qr-code/image','update-webhook-received','update-webhook-message-status','update-webhook-connected','update-webhook-disconnected','send-text'];
        if(!in_array($endpoint,$allowed,true))throw new RuntimeException('Operação inválida.');
        $url='https://api.z-api.io/instances/'.rawurlencode($row['instancia']).'/token/'.rawurlencode($secret['token']).'/'.$endpoint;
        try{
            $opts=['headers'=>['Client-Token'=>$secret['client_token'],'Accept'=>'application/json'],'timeout'=>12,'connect_timeout'=>5,'allow_redirects'=>false,'http_errors'=>false,'verify'=>true];
            if($payload!==null){$opts['json']=$payload;}
            $r=service('curlrequest')->request($method,$url,$opts);
            if($r->getStatusCode()<200||$r->getStatusCode()>=300)throw new RuntimeException('Z-API retornou HTTP '.$r->getStatusCode().'.');
            $v=json_decode($r->getBody(),true,512,JSON_THROW_ON_ERROR);
            if(!is_array($v))throw new RuntimeException('Resposta inválida.');
            return $v;
        }catch(\Throwable $e){throw new RuntimeException('Não foi possível concluir a solicitação à Z-API. Confira a conexão e as credenciais.');}
    }
}
