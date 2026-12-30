<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Libraries\CrmZapi;
use App\Libraries\CrmOmni;
use App\Libraries\CrmOmniApiException;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class CrmZapiController extends CommercialBaseController
{
    public function show():ResponseInterface
    {
        if($denied=$this->authorizeOperations())return $denied;
        $db=db_connect();$r=CrmZapi::config($db);
        $configured=CrmOmni::configured($r);
        // Cache a status probe for 60 seconds while the CRM is being used.
        // Claim the refresh atomically so multiple attendants do not flood the provider.
        if($configured&&CrmZapi::keyReady()&&strtotime($r['atualizado_em'])<time()-60){
            $now=date('Y-m-d H:i:s');
            $db->table('crm_zapi_config')->where('id',1)->where('provedor','omni')->where('instancia',$r['instancia'])->where('atualizado_em',$r['atualizado_em'])->update(['atualizado_em'=>$now]);
            if($db->affectedRows()===1){
                try{$status=CrmOmni::call($r,'status');$connected=($status['connected']??false)===true;}
                catch(Throwable $e){$connected=false;}
                $db->table('crm_zapi_config')->where('id',1)->where('provedor','omni')->where('instancia',$r['instancia'])->where('credenciais',$r['credenciais'])->where('atualizado_em',$now)->update(['conectado'=>(int)$connected]);
            }
            $r=CrmZapi::config($db);$configured=CrmOmni::configured($r);
        }
        $admin=auth('session')->user()->inGroup('admin');
        // Never return the secret key, signing secret, or webhook URL.
        return $this->response->setHeader('Cache-Control','no-store')->setJSON([
            'provedor'=>'omni','configurado'=>$configured,'legado'=>$admin&&$r&&!$configured,
            'conectado'=>$configured&&(bool)$r['conectado'],'webhooks_configurados'=>$configured&&(bool)$r['webhooks_configurados'],
            'chave_pronta'=>CrmZapi::keyReady(),'canal_id'=>$admin&&$configured?$r['instancia']:'',
            'base_publica'=>$admin?($r['base_publica']??''):'',
        ]);
    }
    public function save():ResponseInterface
    {
        if($denied=$this->authorizeAdmin())return $denied;
        if(!CrmZapi::keyReady())return $this->errorResponse(422,'Configure CRM_ZAPI_ENCRYPTION_KEY no .env privado do backend.');
        $p=$this->jsonPayload();
        $inst=is_string($p['canal_id']??null)?trim($p['canal_id']):null;
        $pub=$p['base_publica']??'';
        $key=is_string($p['secret_key']??null)?trim($p['secret_key']):'';
        if(!CrmZapi::identifier($inst)||!is_string($pub)||($pub!==''&&!CrmZapi::publicBase($pub)))return $this->errorResponse(422,'Informe o ID do canal Omni e, se disponível, o domínio HTTPS sem caminho.');
        if($key!==''&&!CrmOmni::secretKey($key))return $this->errorResponse(422,'Informe a chave secreta sk_... da Omni, não a Public Key ou o token do canal.');
        try{
            $db=db_connect();$old=CrmZapi::config($db);
            $same=CrmOmni::configured($old)&&$old['instancia']===$inst;
            if($old&&!$same&&$db->table('crm_conversas')->where('instancia',$inst)->countAllResults())
                return $this->errorResponse(409,'Este ID já possui histórico de outro canal. Não será sobrescrito.');
            if(CrmOmni::configured($old)&&!$same){
                $previous=CrmZapi::decrypt($old['credenciais']);
                if(!empty($previous['webhook_id'])||!empty($old['webhooks_configurados']))return $this->errorResponse(409,'Este CRM já possui webhook de outro canal. Solicite a desvinculação antes de trocar.');
            }
            $secrets=$same?CrmZapi::decrypt($old['credenciais']):['webhook'=>bin2hex(random_bytes(32))];
            if($key!=='')$secrets['secret_key']=$key;
            if(!CrmOmni::secretKey($secrets['secret_key']??null))return $this->errorResponse(422,'Informe a chave secreta da Omni.');
            $base=$pub===''?null:CrmZapi::publicBase($pub);
            $data=['provedor'=>'omni','instancia'=>$inst,'credenciais'=>CrmZapi::encrypt($secrets),'base_publica'=>$base,'conectado'=>0,'webhooks_configurados'=>$same&&$old['base_publica']===$base?(int)$old['webhooks_configurados']:0,'atualizado_em'=>date('Y-m-d H:i:s')];
            // The status route works with disconnected WhatsApp Web channels and validates the credentials.
            $status=CrmOmni::call($data,'status');
            if(!is_bool($status['connected']??null))return $this->errorResponse(502,'A Omni não retornou um status válido.');
            $data['conectado']=(int)$status['connected'];
            if($old)$ok=$db->table('crm_zapi_config')->where('id',1)->update($data);
            else $ok=$db->table('crm_zapi_config')->insert(['id'=>1,...$data]);
            if(!$ok)throw new \RuntimeException('Falha no banco.');
            return $this->responseOK('Configuração salva.');
        }catch(CrmOmniApiException $e){return $this->errorResponse(422,$e->getMessage());}
        catch(Throwable $e){return $this->errorResponse(502,'Não foi possível salvar a configuração. Confira a chave de criptografia e a conexão à Omni.');}
    }
    public function action(string $op):ResponseInterface
    {
        if($denied=$this->authorizeAdmin())return $denied;
        $db=db_connect();$c=CrmOmni::config($db);
        if(!$c)return $this->errorResponse(422,'Salve a configuração Omni primeiro.');
        try{
            if($op==='status'){
                $r=CrmOmni::call($c,'status');
                if(!is_bool($r['connected']??null))return $this->errorResponse(502,'A Omni não retornou um status válido.');
                $connected=$r['connected'];
                $db->table('crm_zapi_config')->where('id',1)->where('provedor','omni')->where('instancia',$c['instancia'])->update(['conectado'=>(int)$connected,'atualizado_em'=>date('Y-m-d H:i:s')]);
                return $this->responseOK($connected?'WhatsApp conectado.':'WhatsApp desconectado.',200,['conectado'=>$connected]);
            }
            if($op==='qr'){
                $r=CrmOmni::call($c,'qr');
                $connected=($r['connected']??false)===true;
                $db->table('crm_zapi_config')->where('id',1)->where('provedor','omni')->where('instancia',$c['instancia'])->update(['conectado'=>(int)$connected,'atualizado_em'=>date('Y-m-d H:i:s')]);
                if($connected)return $this->responseOK('WhatsApp já conectado.',200,['conectado'=>true,'qr'=>null]);
                $qr=CrmOmni::qrImage($r['qrcode']??null);
                if(!$qr)return $this->errorResponse(422,'QR Code ainda indisponível. Aguarde e tente novamente.');
                return $this->responseOK('QR Code gerado.',200,['qr'=>$qr,'conectado'=>false]);
            }
            if($op==='webhooks')return $this->register($db,$c);
            return $this->errorResponse(404,'Operação desconhecida.');
        }catch(CrmOmniApiException $e){return $this->errorResponse(422,$e->getMessage());}
        catch(Throwable $e){return $this->errorResponse(502,'Não foi possível concluir na Omni. Confira conexão, credenciais e domínio.');}
    }
    private function register($db,array $c):ResponseInterface
    {
        $base=CrmZapi::publicBase((string)$c['base_publica']);
        if(!$base)return $this->errorResponse(422,'Informe o domínio HTTPS público do backend. O localhost não recebe webhooks.');
        $secrets=CrmZapi::decrypt($c['credenciais']);
        $url=$base.'/api/crm/zapi/webhook/'.$secrets['webhook'];
        $existing=CrmOmni::call($c,'list_webhooks');
        if(!array_is_list($existing))return $this->errorResponse(502,'A Omni não retornou a lista de webhooks corretamente.');
        // Only manage the webhook owned by this CRM. Match a persisted ID or the exact private URL after an ambiguous create.
        $matches=array_values(array_filter($existing,fn($w)=>is_array($w)&&CrmZapi::identifier($w['id']??null)&&(($w['id']??null)===($secrets['webhook_id']??'')||($w['url']??null)===$url)));
        if(count($matches)>1)return $this->errorResponse(409,'Há mais de um webhook do CRM no canal. Revise as duplicidades no painel antes de continuar.');
        $found=$matches[0]??null;
        $known=$found&&($found['id']??null)===($secrets['webhook_id']??null)&&CrmOmni::webhookSecret($secrets['webhook_secret']??null)&&($found['signing']??false)===true;
        $payload=['url'=>$url,'events'=>CrmOmni::EVENTS,'payloadFormat'=>'DEFAULT','description'=>'Splash CRM'];
        if(!$known)$payload['signing']=true;
        if($found)$payload['status']='ENABLED';
        $r=$found?CrmOmni::call($c,'update_webhook',$payload,$found['id']):CrmOmni::call($c,'create_webhook',$payload);
        if(!CrmZapi::identifier($r['id']??null)||($r['url']??null)!==$url||($r['status']??null)!=='ENABLED'||($r['signing']??false)!==true)return $this->errorResponse(502,'A Omni não confirmou o registro do webhook.');
        if(!$known){
            if(!CrmOmni::webhookSecret($r['secret']??null))return $this->errorResponse(502,'A Omni não retornou o segredo de assinatura do webhook.');
            $secrets['webhook_secret']=$r['secret'];
        }
        $secrets['webhook_id']=$r['id'];
        if(!$db->table('crm_zapi_config')->where('id',1)->where('provedor','omni')->where('instancia',$c['instancia'])->where('credenciais',$c['credenciais'])->update(['credenciais'=>CrmZapi::encrypt($secrets),'webhooks_configurados'=>1,'atualizado_em'=>date('Y-m-d H:i:s')])||$db->affectedRows()!==1)
            return $this->errorResponse(409,'Configuração alterada durante o registro. Atualize e tente novamente.');
        return $this->responseOK('Webhooks registrados. Valide o recebimento pelo domínio público.');
    }
}
