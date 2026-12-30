<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Controllers\BaseController;
use App\Libraries\CrmZapi;
use App\Libraries\CrmOmni;
use App\Libraries\CrmInbox;
use CodeIgniter\HTTP\ResponseInterface;

final class CrmWebhookController extends BaseController
{
    public function receive(string $secret):ResponseInterface
    {
        $reply=fn(int $code)=>$this->response->setStatusCode($code)->setJSON(['ok'=>$code===200])->setHeader('Cache-Control','no-store');
        if(!preg_match('/^[a-f0-9]{64}$/D',$secret))return $reply(404);
        try{
            $db=db_connect();$c=CrmOmni::config($db);
            if(!$c)return $reply(404);
            $s=CrmZapi::decrypt($c['credenciais']);
            if(!hash_equals($s['webhook']??'',$secret))return $reply(404);
            // During creation the provider can deliver before the returned HMAC key is stored.
            if(!CrmOmni::webhookSecret($s['webhook_secret']??null))return $reply(503);
            $key=$this->request->getHeaderLine('x-idempotency-key');
            $delivery=$this->request->getHeaderLine('x-webhook-delivery-id');
            if($delivery===''||strlen($delivery)>256)return $reply(401);
            $raw=$this->request->getBody();
            if(strlen($raw)>262144)return $reply(413);
            $body=CrmOmni::verifiedBody($raw,strtolower(trim($this->request->getHeaderLine('Content-Encoding'))),$this->request->getHeaderLine('x-webhook-signature'),$key,$s['webhook_secret'],time());
            if($body===null)return $reply(401);
            $p=json_decode($body,true,512,JSON_THROW_ON_ERROR);
            $message=$p['message']??null;
            if(!is_array($message)||!is_string($message['channel_id']??null)||!hash_equals($c['instancia'],$message['channel_id']))return $reply(403);
            // Deduplicate using both the signed event key and delivery ID; processing and marker commit together.
            $hash=hash('sha256',$c['instancia']."\n".$key);
            $deliveryHash=hash('sha256',$c['instancia']."\n".$delivery);
            $table=$db->prefixTable('crm_omni_entregas');
            $db->transBegin();
            try{
                $db->query("INSERT INTO `$table` (chave,entrega,processado,criado_em) VALUES (?,?,0,?) ON DUPLICATE KEY UPDATE chave=chave",[$hash,$deliveryHash,date('Y-m-d H:i:s')]);
                $row=$db->query("SELECT chave,processado FROM `$table` WHERE chave=? OR entrega=? FOR UPDATE",[$hash,$deliveryHash])->getRowArray();
                if(!$row)throw new \RuntimeException('Falha na entrega.');
                if(!(bool)$row['processado']){
                    $id=$message['_id']??null;$rank=CrmOmni::statusRank($message);
                    if($rank&&CrmZapi::identifier($id,190))CrmInbox::status($db,$c['instancia'],$id,$rank);
                    elseif(($p['messageEventType']??'')==='NEW_MESSAGE'&&($msg=CrmOmni::inbound($message)))CrmInbox::received($db,$c,$msg);
                    $db->table('crm_omni_entregas')->where('chave',$row['chave'])->update(['processado'=>1]);
                }
                if(!$db->transStatus())throw new \RuntimeException('Falha no processamento.');
                $db->transCommit();
            }catch(\Throwable $e){$db->transRollback();throw $e;}
            return $reply(200);
        }catch(\JsonException $e){return $reply(400);}
        catch(\Throwable $e){log_message('error','CRM Omni webhook: falha de processamento (sem dados pessoais).');return $reply(503);}
    }
}
