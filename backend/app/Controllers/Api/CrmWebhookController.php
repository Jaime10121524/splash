<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Controllers\BaseController;
use App\Libraries\CrmZapi;
use App\Libraries\CrmInbox;
use CodeIgniter\HTTP\ResponseInterface;

final class CrmWebhookController extends BaseController
{
    public function receive(string $secret):ResponseInterface
    {
        $reply=fn(int $code)=>$this->response->setStatusCode($code)->setJSON(['ok'=>$code===200])->setHeader('Cache-Control','no-store');
        if(!preg_match('/^[a-f0-9]{64}$/D',$secret))return $reply(404);
        try{
            $db=db_connect();$c=CrmZapi::config($db);
            if(!$c||!hash_equals(CrmZapi::decrypt($c['credenciais'])['webhook'],$secret))return $reply(404);
            $body=$this->request->getBody();
            if(strlen($body)>262144)return $reply(413);
            $p=json_decode($body,true,512,JSON_THROW_ON_ERROR);
            if(!is_array($p)||!is_string($p['instanceId']??null)||!hash_equals($c['instancia'],$p['instanceId']))return $reply(403);
            switch($p['type']??''){
                case 'ReceivedCallback':if($msg=CrmZapi::payload($p))CrmInbox::received($db,$c,$msg);break;
                case 'MessageStatusCallback':
                    if(($p['isGroup']??false)===false&&is_array($p['ids']??null))foreach(array_slice($p['ids'],0,100) as $id)if(is_string($id))CrmInbox::status($db,$c['instancia'],$id,CrmZapi::rank(is_string($p['status']??null)?$p['status']:''));
                    break;
                case 'ConnectedCallback':
                case 'DisconnectedCallback':
                    $db->table('crm_zapi_config')->where('id',1)->where('instancia',$c['instancia'])->update(['conectado'=>$p['type']==='ConnectedCallback'?1:0,'atualizado_em'=>date('Y-m-d H:i:s')]);break;
            }
            return $reply(200);
        }catch(\JsonException $e){return $reply(400);}
        catch(\Throwable $e){log_message('error','CRM webhook: falha de processamento (sem dados pessoais).');return $reply(503);}
    }
}
