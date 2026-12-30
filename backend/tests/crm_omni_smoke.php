<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Libraries/CrmZapi.php';
require_once dirname(__DIR__).'/app/Libraries/CrmOmniApiException.php';
require_once dirname(__DIR__).'/app/Libraries/CrmOmni.php';
use App\Libraries\CrmOmni as O;
use App\Libraries\CrmZapi as Z;
use App\Libraries\CrmOmniApiException;
function env(string $name,$default=null){return $name==='CRM_ZAPI_ENCRYPTION_KEY'?str_repeat('ab',32):$default;}
function same(mixed $actual,mixed $expected,string $label):void{if($actual!==$expected)throw new RuntimeException($label.': '.var_export($actual,true));}
function rejects(callable $fn,string $label):void{try{$fn();}catch(Throwable $e){return;}throw new RuntimeException($label);}
function service($name,...$args){
    same($name,'curlrequest','Cliente HTTP');
    return new class {
        function request($method,$url,$options){
            $GLOBALS['request']=['method'=>$method,'url'=>$url,'options'=>$options];
            return new class {
                function getStatusCode(){return $GLOBALS['responseCode']??200;}
                function getBody(){return json_encode($GLOBALS['responseBody']??['connected'=>false]);}
            };
        }
    };
}
$key='sk_live_test_only_0123456789';$s=['secret_key'=>$key,'webhook'=>str_repeat('d',64)];
$row=['provedor'=>'omni','instancia'=>'CHANNEL-123','credenciais'=>Z::encrypt($s)];
same(O::configured($row),true,'Omni ativa');same(O::configured(['provedor'=>'legado']),false,'Legado não ativo');
foreach(['pk_live_0123456789','ABC123','sk_live_foo bar','sk_live_foo\r\nheader'] as $bad)same(O::secretKey($bad),false,'Rejeita chave inválida');
same(O::secretKey($key),true,'Aceita secret key');
$root='https://api.omni.z-api.io/v1/channels/CHANNEL-123/';
same(O::call($row,'status'),['connected'=>false],'Status');
same($GLOBALS['request']['method'],'GET','Status GET');same($GLOBALS['request']['url'],$root.'zapi/status','Status nativo');same($GLOBALS['request']['options']['headers']['Authorization'],'Bearer '.$key,'Bearer');
same($GLOBALS['request']['options']['allow_redirects'],false,'Não segue redirect');same(str_contains($GLOBALS['request']['url'],$key),false,'Segredo fora da URL');
O::call($row,'qr');same($GLOBALS['request']['url'],$root.'zapi/qr-code/image','QR nativo');
$png='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j5JkAAAAASUVORK5CYII=';
same(O::qrImage($png),'data:image/png;base64,'.$png,'QR base64');same(O::qrImage('data:image/png;base64,'.$png),'data:image/png;base64,'.$png,'QR data URI');same(O::qrImage('data:image/svg+xml,<svg/>'),null,'QR inválido');
$body=O::textRequest('5598999991234','Olá!');
same($body,['recipient'=>['identifier'=>'5598999991234'],'content'=>['type'=>'TEXT','body'=>['message'=>'Olá!']]],'Contrato de texto');
$GLOBALS['responseBody']=['messageId'=>'MSG-123'];same(O::call($row,'send',$body),['messageId'=>'MSG-123'],'Resposta envio');same($GLOBALS['request']['url'],$root.'messages','Rota envio');same($GLOBALS['request']['options']['json'],$body,'Corpo envio');
O::call($row,'list_webhooks');same($GLOBALS['request']['url'],$root.'webhooks','Lista');
O::call($row,'create_webhook',['signing'=>true]);same($GLOBALS['request']['method'],'POST','Cria webhook');
O::call($row,'update_webhook',['status'=>'ENABLED'],'OWN-ID');same($GLOBALS['request']['method'],'PATCH','Atualiza webhook');same($GLOBALS['request']['url'],$root.'webhooks/OWN-ID','Somente ID autorizado');
rejects(fn()=>O::call($row,'update_webhook',[],'../unsafe'),'Rejeita endpoint injetado');
// Failure modes are distinct from authenticated user-session errors.
$GLOBALS['responseBody']=['error'=>['errors'=>[['name'=>'NEED_SIGN_ZAPI']]]];$GLOBALS['responseCode']=422;
try{O::call($row,'qr');throw new RuntimeException('Esperava erro Omni');}catch(CrmOmniApiException $e){same($e->reason,'NEED_SIGN_ZAPI','Assinatura pendente');same($e->rejected(),true,'Recusa explícita');}
$GLOBALS['responseCode']=401;$GLOBALS['responseBody']=['error'=>'Authorization invalid'];
try{O::call($row,'status');throw new RuntimeException('Esperava erro Omni');}catch(CrmOmniApiException $e){same($e->httpStatus,401,'Chave recusada');}
$GLOBALS['responseCode']=503;
try{O::call($row,'send',$body);throw new RuntimeException('Esperava erro Omni');}catch(CrmOmniApiException $e){same($e->rejected(),false,'Falha ambígua');}
// Webhook diagnostics are actionable, identify the actual operation and never echo unknown sensitive details.
foreach([
    [422,['error'=>'Webhook management requires an active workspace'],'list_webhooks','workspace Omni precisa estar ativo','listar webhooks'],
    [400,['subCode'=>'INVALID_REQUEST','error'=>'Webhook URL not allowed: the host must resolve only to public addresses'],'create_webhook','domínio como público','criar webhook'],
    [400,['error'=>['errors'=>[['name'=>'INVALID_REQUEST','message'=>'events contains an unknown or empty event name']]]],'create_webhook','tipos de evento','criar webhook'],
    [503,['error'=>'Could not verify the webhook URL now, try again'],'update_webhook','verificar o DNS','atualizar webhook'],
] as [$status,$response,$operation,$message,$stage]){
    $GLOBALS['responseCode']=$status;$GLOBALS['responseBody']=$response;
    try{O::call($row,$operation,null,'OWN-ID');throw new RuntimeException('Esperava erro de webhook');}
    catch(CrmOmniApiException $e){
        same(str_contains($e->getMessage(),$message),true,'Motivo específico');
        same(str_contains($e->getMessage(),$stage),true,'Etapa específica');
        same(str_contains($e->getMessage(),'HTTP '.$status),true,'Status original');
    }
}
$private='https://private.example/api/crm/zapi/webhook/'.str_repeat('f',64);
$error=CrmOmniApiException::fromResponse(400,['error'=>$private,'message'=>$key],'create_webhook');
same(str_contains($error->getMessage(),$private),false,'URL privada não aparece');
same(str_contains($error->getMessage(),$key),false,'Chave secreta não aparece');
same($error->reason,'','Motivo desconhecido não armazenado');
same(str_contains($error->getMessage(),'HTTP 400'),true,'Diagnóstico fallback');
$secret=str_repeat('2a',32);$now=1798473600;$idempotency='webhook.delivery.event:0:123';
$message=['_id'=>'MSG-123','channel_id'=>'CHANNEL-123','metadata'=>['from_me'=>false,'middleware'=>'Z_API_WHATSAPP'],'sender'=>['identifier'=>'5598999991234','name'=>' Ana '],'contents'=>[['type'=>'TEXT','message'=>'Olá!','internal_information'=>[]]],'attachments'=>[]];
$raw=json_encode(['message'=>$message,'messageEventType'=>'NEW_MESSAGE'],JSON_UNESCAPED_UNICODE);
$signature='t='.$now.',v1='.hash_hmac('sha256',$now."\nwebhook.delivery.event\n0\n123\n".$raw,$secret);
same(O::verifiedBody($raw,'',$signature,$idempotency,$secret,$now),$raw,'HMAC');
same(O::verifiedBody(gzencode($raw),'gzip',$signature,$idempotency,$secret,$now),$raw,'HMAC gzip');
same(O::verifiedBody($raw.' ','',$signature,$idempotency,$secret,$now),null,'Corpo adulterado');
same(O::verifiedBody($raw,'',$signature,'webhook.delivery.event:0:124',$secret,$now),null,'Offset adulterado');
same(O::verifiedBody($raw,'',$signature,$idempotency,$secret,$now+301),null,'Replay antigo');
same(O::verifiedBody($raw,'',$signature,$idempotency,str_repeat('3a',32),$now),null,'Segredo errado');
same(O::verifiedBody('invalid','gzip',$signature,$idempotency,$secret,$now),null,'Gzip inválido');
// Official test vector from the signature spec, not a live credential.
$vectorSecret='a7f3c81e9d2b4605f1a8c3e7b9d40f6218273645a8b9c0d1e2f3041526374859';
$vectorBody='[{"field":"message_template_status_update","identifier":"01A0A4FBC8CD7DCBBBFAA8382F5514A5","type":"TEMPLATE_STATUS","value":{"event":"APPROVED","message_template_category":"UTILITY","message_template_id":"1587155656151346","message_template_language":"pt_BR","message_template_name":"exemplo_teste_assinatura_webhook","reason":"NONE"},"waba_id":"845974408299669"}]';
same(O::verifiedBody($vectorBody,'','t=1789474359,v1=c9a6812419c87dc26841fd802f1b4704f7dfe868b178ba55f9c432642be67230','webhook.delivery.event:0:539402',$vectorSecret,1789474359),$vectorBody,'Vetor oficial HMAC');
same(O::inbound($message),['telefone'=>'5598999991234','provider_id'=>'MSG-123','nome'=>'Ana','tipo'=>'texto','texto'=>'Olá!'],'Mensagem individual');
$group=$message;$group['contents'][0]['internal_information']=['group_id'=>'123-group'];same(O::inbound($group),null,'Ignora grupos');
$fromMe=$message;$fromMe['metadata']['from_me']=true;same(O::inbound($fromMe),null,'Ignora eco de saída');
$lid=$message;$lid['sender']['identifier']='123456789@lid';same(O::inbound($lid),null,'Não interpreta LID como telefone');
$media=$message;$media['contents']=[];$media['attachments']=[['type'=>'IMAGE','caption'=>'Foto']];same(O::inbound($media)['tipo'],'image','Identifica mídia');
$callback=['_id'=>'MSG-123','channel_id'=>'CHANNEL-123','metadata'=>['from_me'=>true],'contents'=>[['type'=>'MessageStatusCallback','state'=>['name'=>'RECEIVED']]]];
same(O::statusRank($callback),3,'Entregue');same(O::inbound($callback),null,'Status não vira lead');
$callback['contents'][0]['state']['name']='READ';same(O::statusRank($callback),4,'Lido');
same(O::statusRank(['contents'=>[['type'=>'ErrorCallback']]]),2,'Falha');
same(O::rankName(0),'pendente','Aceite não é entrega');same(O::rankName(2),'falhou','Falha explícita');same(O::rankName(4),'lido','Lido');
echo "OK: Omni API nativa/Bearer, QR, mensagens, webhooks assinados/gzip, status e erros.\n";
