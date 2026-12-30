<?php
declare(strict_types=1);
namespace App\Libraries;

use RuntimeException;

final class CrmOmni
{
    public const EVENTS=['MESSAGE_RECEIVED','MESSAGE_STATUS','MESSAGE_DELIVERY'];
    public static function configured(?array $row):bool
    {
        return ($row['provedor']??null)==='omni';
    }
    public static function secretKey(mixed $s):bool
    {
        return is_string($s)&&strlen($s)<=256&&preg_match('/^sk_[a-z0-9_]{10,253}$/D',$s)===1;
    }
    public static function config($db):?array
    {
        $c=CrmZapi::config($db);
        return self::configured($c)?$c:null;
    }
    /** Fixed HTTPS host and paths. Secret only in Authorization, never in URL. */
    public static function call(array $row,string $operation,?array $payload=null,?string $webhookId=null):array
    {
        if(!self::configured($row)||!CrmZapi::identifier($row['instancia']??null))throw new RuntimeException('Configure o canal Omni.');
        $s=CrmZapi::decrypt($row['credenciais']);
        if(!self::secretKey($s['secret_key']??null))throw new RuntimeException('Configure a chave secreta Omni.');
        [$method,$path]=match($operation){
            'status'=>['GET','zapi/status'],
            'qr'=>['GET','zapi/qr-code/image'],
            'send'=>['POST','messages'],
            'list_webhooks'=>['GET','webhooks'],
            'create_webhook'=>['POST','webhooks'],
            'update_webhook'=>['PATCH','webhooks/'.(CrmZapi::identifier($webhookId)?rawurlencode($webhookId):throw new RuntimeException('Webhook inválido.'))],
            default=>throw new RuntimeException('Operação inválida.'),
        };
        $url='https://api.omni.z-api.io/v1/channels/'.rawurlencode($row['instancia']).'/'.$path;
        $opts=['headers'=>['Authorization'=>'Bearer '.$s['secret_key'],'Accept'=>'application/json','Content-Type'=>'application/json'],'timeout'=>12,'connect_timeout'=>5,'allow_redirects'=>false,'http_errors'=>false,'verify'=>true];
        if($payload!==null)$opts['json']=$payload;
        try{
            // Separate client so prior request options / body cannot be shared.
            $r=service('curlrequest',[],null,null,false)->request($method,$url,$opts);
            $code=$r->getStatusCode();$v=json_decode($r->getBody(),true);
        }catch(\Throwable $e){throw new RuntimeException('Não foi possível confirmar a solicitação à Omni.');}
        if($code<200||$code>=300){
            $reason=$v['subCode']??$v['error']['errors'][0]['name']??$v['error']??'';
            throw new CrmOmniApiException($code,is_string($reason)?$reason:'');
        }
        if(!is_array($v))throw new RuntimeException('Resposta Omni inválida.');
        return $v;
    }
    public static function textRequest(string $phone,string $text):array
    {
        return ['recipient'=>['identifier'=>$phone],'content'=>['type'=>'TEXT','body'=>['message'=>$text]]];
    }
    public static function qrImage(mixed $raw):?string
    {
        if(!is_string($raw)||strlen($raw)>500000)return null;
        $v=preg_replace('#^data:image/png;base64,#','',$raw);
        $bytes=base64_decode($v,true);
        return $bytes&&str_starts_with($bytes,"\x89PNG\r\n\x1a\n")?'data:image/png;base64,'.$v:null;
    }
    public static function webhookSecret(mixed $s):bool
    {
        return is_string($s)&&preg_match('/^[a-fA-F0-9]{64}$/D',$s)===1;
    }
    /** Signature is verified before parsing JSON. gzip must be decoded first. */
    public static function verifiedBody(string $raw,string $encoding,string $signature,string $key,string $secret,int $now):?string
    {
        if(strlen($raw)>262144||!self::webhookSecret($secret))return null;
        if($encoding==='gzip'){
            $raw=@gzdecode($raw,262145);
            if(!is_string($raw)||strlen($raw)>262144)return null;
        }elseif($encoding!==''&&$encoding!=='identity')return null;
        if(!preg_match('/^t=([0-9]{1,12}),\s*v1=([a-f0-9]{64})$/D',trim($signature),$sig))return null;
        if(abs($now-(int)$sig[1])>300)return null;
        if(strlen($key)>256||!preg_match('/^([A-Za-z0-9_.:-]+):([0-9]+):([0-9]+)$/D',$key,$match))return null;
        $canonical=implode("\n",[$sig[1],$match[1],$match[2],$match[3],$raw]);
        $expected=hash_hmac('sha256',$canonical,$secret);
        return hash_equals($expected,$sig[2])?$raw:null;
    }
    private static function group(array $message):bool
    {
        foreach(['contents','attachments'] as $field)foreach(is_array($message[$field]??null)?$message[$field]:[] as $item){
            if(!is_array($item))continue;
            $info=$item['internal_information']??[];
            if(is_array($info)&&(!empty($info['group_id'])||!empty($info['group_name'])))return true;
        }
        return false;
    }
    /** Normalized DEFAULT webhook payload for individual inbound messages. */
    public static function inbound(array $message):?array
    {
        if(($message['metadata']['from_me']??null)!==false||self::group($message))return null;
        $phone=$message['sender']['identifier']??null;$id=$message['_id']??null;
        if(!is_string($phone)||!preg_match('/^[1-9][0-9]{7,14}$/D',$phone)||!CrmZapi::identifier($id,190))return null;
        $name=$message['sender']['name']??$phone;
        if(!is_string($name)||trim($name)==='')$name=$phone;
        $type='outro';$text='Mensagem de formato ainda não suportado.';
        foreach(is_array($message['contents']??null)?$message['contents']:[] as $item){
            if(!is_array($item))continue;
            if(in_array($item['type']??null,['MessageStatusCallback','DeliveryCallback','ErrorCallback'],true))return null;
            if(($item['type']??null)==='TEXT'&&is_string($item['message']??null)){$type='texto';$text=$item['message'];break;}
        }
        if($type==='outro')foreach(is_array($message['attachments']??null)?$message['attachments']:[] as $a){
            $labels=['IMAGE'=>'Imagem','VIDEO'=>'Vídeo','AUDIO'=>'Áudio','DOCUMENT'=>'Documento','STICKER'=>'Figurinha'];
            if(!is_array($a)||!is_string($a['type']??null)||!isset($labels[$a['type']]))continue;
            $type=strtolower($a['type']);$text='['.$labels[$a['type']].'] '.(is_string($a['caption']??null)?$a['caption']:'Mídia ainda não disponível nesta versão.');break;
        }
        return ['telefone'=>$phone,'provider_id'=>$id,'nome'=>mb_substr(trim($name),0,150),'tipo'=>$type,'texto'=>mb_substr($text,0,12000)];
    }
    // A late failure cannot override positive delivery; later delivery can correct a failure.
    public static function rank(string $state):int
    {
        return ['SENT'=>1,'FAILED'=>2,'ERROR'=>2,'RECEIVED'=>3,'DELIVERED'=>3,'READ'=>4,'PLAYED'=>5][$state]??0;
    }
    public static function rankName(int $rank):string
    {
        return [0=>'pendente',1=>'enviado',2=>'falhou',3=>'entregue',4=>'lido',5=>'lido'][$rank]??'pendente';
    }
    public static function statusRank(array $message):int
    {
        if(($message['metadata']['from_me']??true)!==true||self::group($message))return 0;
        $rank=0;
        foreach(is_array($message['contents']??null)?$message['contents']:[] as $item){
            if(!is_array($item))continue;
            $type=$item['type']??'';
            if($type==='ErrorCallback')$rank=max($rank,2);
            if($type==='DeliveryCallback')$rank=max($rank,!empty($item['error'])?2:1);
            if($type==='MessageStatusCallback'&&is_string($item['state']['name']??null))$rank=max($rank,self::rank($item['state']['name']));
        }
        return $rank;
    }
}
