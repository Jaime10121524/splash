<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Libraries/CrmZapi.php';
use App\Libraries\CrmZapi as Z;
function env(string $name,$default=null){return $GLOBALS['testEnv'][$name]??$default;}
function same(mixed $a,mixed $b,string $label):void{if($a!==$b)throw new RuntimeException($label);}
function rejects(callable $action,string $label):void{try{$action();}catch(Throwable $e){return;}throw new RuntimeException($label);}
same(Z::keyReady(),false,'Sem chave');
$GLOBALS['testEnv']['CRM_ZAPI_ENCRYPTION_KEY']=str_repeat('ab',32);
same(Z::keyReady(),true,'Chave válida');
$secrets=['token'=>'fake-token','client_token'=>'fake-client','webhook'=>'fake-secret'];
$encrypted=Z::encrypt($secrets);
same(Z::decrypt($encrypted),$secrets,'Criptografia reversível apenas com chave');
same(str_contains($encrypted,'fake-token'),false,'Sem token em claro');
same($encrypted===Z::encrypt($secrets),false,'IV único');
$t=base64_decode($encrypted);$t[28]=chr(ord($t[28])^1);
rejects(fn()=>Z::decrypt(base64_encode($t)),'Rejeita adulteração');
$GLOBALS['testEnv']['CRM_ZAPI_ENCRYPTION_KEY']=str_repeat('cd',32);
rejects(fn()=>Z::decrypt($encrypted),'Rejeita chave errada');
same(Z::publicBase('https://example.com/'),'https://example.com','Domínio HTTPS');
foreach(['http://example.com','https://localhost','https://127.0.0.1','https://user@example.com','https://example.com/path','https://example.com?token=x'] as $url)same(Z::publicBase($url),null,'Rejeita URL inválida');
$p=['type'=>'ReceivedCallback','fromMe'=>false,'isGroup'=>false,'phone'=>'5598999991234','messageId'=>'TEST_A.12','senderName'=>' Ana ','text'=>['message'=>'Olá!']];
same(Z::payload($p),['telefone'=>'5598999991234','provider_id'=>'TEST_A.12','nome'=>'Ana','tipo'=>'texto','texto'=>'Olá!'],'Mensagem recebida');
foreach([['fromMe'=>true],['isGroup'=>true],['isStatusReply'=>true],['phone'=>'broken'],['messageId'=>[]]] as $changes)same(Z::payload(array_replace($p,$changes)),null,'Ignora callback inválido');
$m=$p;unset($m['text']);$m['image']=['caption'=>'Foto teste'];
same(Z::payload($m)['tipo'],'image','Identifica mídia');
same(Z::rank('SENT'),1,'Enviado');same(Z::rank('RECEIVED'),2,'Entregue');same(Z::rank('READ'),3,'Lido');same(Z::rank('PLAYED'),4,'Reproduzido');same(Z::rank('unknown'),0,'Desconhecido');
echo "OK: validação de webhook, status, URL e criptografia de credenciais.\n";
