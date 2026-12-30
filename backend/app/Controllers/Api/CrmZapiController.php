<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Libraries\CrmZapi;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class CrmZapiController extends CommercialBaseController
{
    public function show():ResponseInterface
    {
        if($denied=$this->authorizeOperations())return $denied;
        $r=CrmZapi::config(db_connect());
        // No encrypted credentials or webhook URL in any response.
        $admin=auth('session')->user()->inGroup('admin');
        return $this->response->setHeader('Cache-Control','no-store')->setJSON(['configurado'=>(bool)$r,'conectado'=>(bool)($r['conectado']??false),'webhooks_configurados'=>(bool)($r['webhooks_configurados']??false),'chave_pronta'=>CrmZapi::keyReady(),'instancia'=>$admin?($r['instancia']??''):'','base_publica'=>$admin?($r['base_publica']??''):'']);
    }
    public function save():ResponseInterface
    {
        if($denied=$this->authorizeAdmin())return $denied;
        if(!CrmZapi::keyReady())return $this->errorResponse(422,'Configure CRM_ZAPI_ENCRYPTION_KEY no .env privado do backend.');
        $p=$this->jsonPayload();$inst=$p['instancia']??null;$pub=$p['base_publica']??'';
        if(!CrmZapi::identifier($inst)||!is_string($pub)||($pub!==''&&!CrmZapi::publicBase($pub)))return $this->errorResponse(422,'Informe a instância e, se disponível, o domínio HTTPS sem caminho.');
        try{
            $db=db_connect();$old=CrmZapi::config($db);
            if($old&&$old['instancia']!==$inst&&$db->table('crm_conversas')->countAllResults())return $this->errorResponse(409,'Não é possível trocar a instância com histórico de conversas nesta versão.');
            $secrets=$old&&$old['instancia']===$inst?CrmZapi::decrypt($old['credenciais']):['webhook'=>bin2hex(random_bytes(32))];
            foreach(['token','client_token'] as $field){
                if(isset($p[$field])&&$p[$field]!==''){if(!CrmZapi::identifier($p[$field],256))return $this->errorResponse(422,'Token inválido.');$secrets[$field]=$p[$field];}
                if(empty($secrets[$field]))return $this->errorResponse(422,'Informe os dois tokens da Z-API.');
            }
            $data=['instancia'=>$inst,'credenciais'=>CrmZapi::encrypt($secrets),'base_publica'=>$pub===''?null:CrmZapi::publicBase($pub),'conectado'=>0,'webhooks_configurados'=>0,'atualizado_em'=>date('Y-m-d H:i:s')];
            if($old)$ok=$db->table('crm_zapi_config')->where('id',1)->update($data);
            else $ok=$db->table('crm_zapi_config')->insert(['id'=>1,...$data]);
            if(!$ok)throw new \RuntimeException('Falha no banco.');
            return $this->responseOK('Configuração salva.');
        }catch(Throwable $e){return $this->errorResponse(500,'Não foi possível salvar a configuração. Confira a chave de criptografia.');}
    }
    public function action(string $op):ResponseInterface
    {
        if($denied=$this->authorizeAdmin())return $denied;
        $db=db_connect();$c=CrmZapi::config($db);
        if(!$c)return $this->errorResponse(422,'Salve a configuração primeiro.');
        try{
            if($op==='status'){
                $r=CrmZapi::call($c,'GET','status');$connected=($r['connected']??false)===true;
                $db->table('crm_zapi_config')->where('id',1)->update(['conectado'=>(int)$connected,'atualizado_em'=>date('Y-m-d H:i:s')]);
                return $this->responseOK($connected?'WhatsApp conectado.':'WhatsApp desconectado.',200,['conectado'=>$connected]);
            }
            if($op==='qr'){
                $r=CrmZapi::call($c,'GET','qr-code/image');$v=$r['value']??$r['image']??'';
                if(!is_string($v)||strlen($v)>500000)return $this->errorResponse(502,'QR Code indisponível.');
                $v=preg_replace('#^data:image/png;base64,#','',$v);$bytes=base64_decode($v,true);
                if(!$bytes||!str_starts_with($bytes,"\x89PNG\r\n\x1a\n"))return $this->errorResponse(502,'A Z-API não retornou um QR Code PNG válido. Verifique se já está conectado.');
                return $this->responseOK('QR Code gerado.',200,['qr'=>'data:image/png;base64,'.$v]);
            }
            if($op==='webhooks'){
                $base=CrmZapi::publicBase((string)$c['base_publica']);
                if(!$base)return $this->errorResponse(422,'Informe o domínio HTTPS público do backend. O localhost não recebe webhooks.');
                $url=$base.'/api/crm/zapi/webhook/'.CrmZapi::decrypt($c['credenciais'])['webhook'];
                foreach(['update-webhook-received','update-webhook-message-status','update-webhook-connected','update-webhook-disconnected'] as $endpoint)CrmZapi::call($c,'PUT',$endpoint,['value'=>$url]);
                $db->table('crm_zapi_config')->where('id',1)->update(['webhooks_configurados'=>1,'atualizado_em'=>date('Y-m-d H:i:s')]);
                return $this->responseOK('Webhooks registrados. Valide o recebimento pelo domínio público.');
            }
            return $this->errorResponse(404,'Operação desconhecida.');
        }catch(Throwable $e){return $this->errorResponse(502,'Não foi possível concluir na Z-API. Confira conexão, credenciais e domínio.');}
    }
}
