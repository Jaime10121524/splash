<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Libraries\CrmZapi;
use App\Libraries\CrmOmni;
use App\Libraries\CrmOmniApiException;
use App\Libraries\CrmInbox;
use App\Libraries\CrmLeadRules;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

final class CrmInboxController extends CommercialBaseController
{
    private function scope($builder)
    {
        $user=auth('session')->user();
        if(!$user->inGroup('admin')){
            $builder->groupStart()->where('responsavel_usuario_id',(int)$user->id);
            if($user->inGroup('operador','gerente'))$builder->orWhere('responsavel_usuario_id',null);
            $builder->groupEnd();
        }
        return $builder;
    }
    private function isMineOrAdmin(array $conv):bool
    {
        $u=auth('session')->user();
        return $conv['responsavel_usuario_id']!==null&&($u->inGroup('admin')||(int)$conv['responsavel_usuario_id']===(int)$u->id);
    }
    public function index():ResponseInterface
    {
        if($denied=$this->authorizeOperations())return $denied;
        $q=trim((string)$this->request->getGet('q'));
        if(mb_strlen($q)>120)return $this->errorResponse(422,'Pesquisa muito longa.');
        $page=max(1,min(100000,(int)($this->request->getGet('page')?:1)));
        $db=db_connect();
        $b=$this->scope($db->table('crm_conversas'));
        if($q!==''){
            $b->groupStart()->like('nome',$q,'after');$digits=preg_replace('/\D/','',$q);
            if(strlen($digits)>=2)$b->orLike('telefone',$digits,'after')->orLike('telefone','55'.$digits,'after');
            $b->groupEnd();
        }
        $total=$b->countAllResults(false);
        $rows=$b->orderBy('atualizado_em','DESC')->orderBy('id','DESC')->limit(30,($page-1)*30)->get()->getResultArray();
        foreach($rows as &$row)unset($row['instancia']);
        return $this->response->setHeader('Cache-Control','no-store')->setJSON(['conversas'=>$rows,'total'=>(int)$total,'page'=>$page]);
    }
    public function messages(int|string $id):ResponseInterface
    {
        if($denied=$this->authorizeOperations())return $denied;
        $db=db_connect();$conv=$this->scope($db->table('crm_conversas'))->where('id',(int)$id)->get()->getRowArray();
        if(!$conv)return $this->errorResponse(404,'Conversa não encontrada.');
        $before=max(0,(int)$this->request->getGet('before'));
        $b=$db->table('crm_mensagens')->select('id,direcao,tipo,texto,situacao,criado_em,autor_usuario_id')->where('conversa_id',(int)$id);
        if($before)$b->where('id <',$before);
        $rows=$b->orderBy('id','DESC')->limit(51)->get()->getResultArray();
        $more=count($rows)>50;$rows=array_reverse(array_slice($rows,0,50));
        $can=$this->isMineOrAdmin($conv);
        $active=CrmOmni::config($db);$canalAtivo=$active&&$active['instancia']===$conv['instancia'];
        unset($conv['instancia']);
        return $this->response->setHeader('Cache-Control','no-store')->setJSON(['conversa'=>$conv,'mensagens'=>$rows,'mais'=>$more,'pode_enviar'=>$can,'canal_ativo'=>(bool)$canalAtivo]);
    }
    public function claim(int|string $id):ResponseInterface
    {
        if($denied=$this->authorizeOperations())return $denied;
        $db=db_connect();$uid=(int)auth('session')->user()->id;
        $db->transBegin();
        try{
            $conv=$this->scope($db->table('crm_conversas'))->where('id',(int)$id)->get()->getRowArray();
            if(!$conv){$db->transRollback();return $this->errorResponse(404,'Conversa não encontrada.');}
            if($conv['responsavel_usuario_id']!==null){$db->transRollback();return $this->errorResponse(409,'Conversa já atribuída.');}
            $lead=$db->table('crm_leads')->where('telefone',$conv['telefone'])->get()->getRowArray();
            if($lead&&(int)$lead['responsavel_usuario_id']!==$uid){$db->transRollback();return $this->errorResponse(409,'Contato já pertence a outro responsável.');}
            if(!$db->table('crm_conversas')->where('id',(int)$id)->where('responsavel_usuario_id',null)->update(['responsavel_usuario_id'=>$uid,'lead_id'=>$lead['id']??null]))throw new \RuntimeException('Falha na atribuição.');
            if($db->affectedRows()!==1){$db->transRollback();return $this->errorResponse(409,'Outro atendente assumiu a conversa.');}
            if(!$lead){
                $now=date('Y-m-d H:i:s');
                if(!$db->table('crm_leads')->insert(['nome'=>$conv['nome'],'telefone'=>$conv['telefone'],'etapa'=>'atendimento','origem'=>'WhatsApp','responsavel_usuario_id'=>$uid,'versao'=>1,'criado_em'=>$now,'atualizado_em'=>$now]))throw new \RuntimeException('Falha no lead.');
                $lid=(int)$db->insertID();
                $db->table('crm_lead_eventos')->insert(['lead_id'=>$lid,'usuario_id'=>$uid,'acao'=>'criado','etapa_nova'=>'atendimento','criado_em'=>$now]);
                $db->table('crm_conversas')->where('id',(int)$id)->update(['lead_id'=>$lid]);
            }
            $this->commitOrFail($db);return $this->responseOK('Atendimento assumido.');
        }catch(Throwable $e){$db->transRollback();return $this->errorResponse(409,'Não foi possível assumir. Atualize a conversa.');}
    }
    public function start():ResponseInterface
    {
        if($denied=$this->authorizeOperations())return $denied;
        $p=$this->jsonPayload();$phone=CrmLeadRules::phone($p['telefone']??null);
        $name=$this->cleanText($p['nome']??null,150,true);
        if(!$phone||!is_string($name)||($p['autorizado']??false)!==true)return $this->errorResponse(422,'Informe nome, telefone e confirme autorização do contato.');
        $db=db_connect();$c=CrmOmni::config($db);
        if(!$c)return $this->errorResponse(422,'Configure a Z-API Omni primeiro.');
        $uid=(int)auth('session')->user()->id;
        $db->transBegin();
        try{
            $lead=$db->table('crm_leads')->where('telefone',$phone)->get()->getRowArray();
            if($lead&&(int)$lead['responsavel_usuario_id']!==$uid&&!auth('session')->user()->inGroup('admin')){
                $db->transRollback();return $this->errorResponse(403,'Contato de outro responsável.');
            }
            $conv=CrmInbox::conversation($db,$c['instancia'],$phone,$name,$lead);
            if($conv['responsavel_usuario_id']!==null&&!$this->isMineOrAdmin($conv)){$db->transRollback();return $this->errorResponse(403,'Conversa de outro responsável.');}
            if($conv['responsavel_usuario_id']===null){
                $owner=$lead?(int)$lead['responsavel_usuario_id']:$uid;
                if(!$db->table('crm_conversas')->where('id',$conv['id'])->where('responsavel_usuario_id',null)->update(['responsavel_usuario_id'=>$owner]))throw new \RuntimeException('Falha na atribuição.');
                if(!$db->affectedRows())throw new \RuntimeException('Atribuição concorrente.');
            }else $owner=(int)$conv['responsavel_usuario_id'];
            if(!$lead){
                $now=date('Y-m-d H:i:s');
                if(!$db->table('crm_leads')->insert(['nome'=>$name,'telefone'=>$phone,'etapa'=>'atendimento','origem'=>'WhatsApp','responsavel_usuario_id'=>$owner,'versao'=>1,'criado_em'=>$now,'atualizado_em'=>$now]))throw new \RuntimeException('Falha no lead.');
                $lid=(int)$db->insertID();
                $db->table('crm_lead_eventos')->insert(['lead_id'=>$lid,'usuario_id'=>$uid,'acao'=>'criado','etapa_nova'=>'atendimento','criado_em'=>$now]);
            }else $lid=(int)$lead['id'];
            $db->table('crm_conversas')->where('id',$conv['id'])->update(['lead_id'=>$lid]);
            $this->commitOrFail($db);return $this->responseOK('Conversa aberta.',201,['conversa_id'=>(int)$conv['id']]);
        }catch(Throwable $e){$db->transRollback();return $this->errorResponse(409,'Não foi possível abrir a conversa.');}
    }
    public function read(int|string $id):ResponseInterface
    {
        if($denied=$this->authorizeOperations())return $denied;
        $db=db_connect();$conv=$this->scope($db->table('crm_conversas'))->where('id',(int)$id)->get()->getRowArray();
        if(!$conv||!$this->isMineOrAdmin($conv))return $this->errorResponse(403,'Assuma o atendimento para marcar como lido.');
        // Only clear the count if no new message arrived since the displayed snapshot.
        $p=$this->jsonPayload();$last=(int)($p['ultima_id']??0);
        $latest=$db->table('crm_mensagens')->selectMax('id','max_id')->where('conversa_id',(int)$id)->get()->getRowArray();
        if($last>0&&$last===(int)($latest['max_id']??0))
            $db->table('crm_conversas')->where('id',(int)$id)->where('nao_lidas',(int)$conv['nao_lidas'])->update(['nao_lidas'=>0]);
        return $this->responseOK('Conversa atualizada.');
    }
    public function send(int|string $id):ResponseInterface
    {
        if($denied=$this->authorizeOperations())return $denied;
        $p=$this->jsonPayload();$text=$this->cleanText($p['texto']??null,4000,true);$req=$p['request_id']??null;
        if(!is_string($text)||!is_string($req)||!preg_match('/^[a-f0-9-]{36}$/D',$req))return $this->errorResponse(422,'Mensagem inválida.');
        $db=db_connect();$conv=$this->scope($db->table('crm_conversas'))->where('id',(int)$id)->get()->getRowArray();
        if(!$conv||!$this->isMineOrAdmin($conv))return $this->errorResponse(403,'Assuma o atendimento antes de enviar.');
        $previous=$db->table('crm_mensagens')->where('request_id',$req)->get()->getRowArray();
        if($previous){
            if((int)$previous['conversa_id']!==(int)$id)return $this->errorResponse(409,'Operação já utilizada.');
            return $this->responseOK('Mensagem já registrada.',200,['situacao'=>$previous['situacao']]);
        }
        $c=CrmOmni::config($db);
        if(!$c||$c['instancia']!==$conv['instancia']||!(bool)$c['conectado'])return $this->errorResponse(409,'Verifique a conexão do WhatsApp antes de enviar.');
        $now=date('Y-m-d H:i:s');
        // Commit intent before calling the provider; a failed or timed-out response is ambiguous.
        try{
            if(!$db->table('crm_mensagens')->insert(['conversa_id'=>(int)$id,'instancia'=>$c['instancia'],'request_id'=>$req,'autor_usuario_id'=>(int)auth('session')->user()->id,'direcao'=>'saida','tipo'=>'texto','texto'=>$text,'situacao'=>'pendente','criado_em'=>$now]))throw new \RuntimeException('Falha ao registrar.');
            $mid=(int)$db->insertID();
        }catch(Throwable $e){return $this->errorResponse(409,'Não foi possível registrar. Atualize a conversa antes de repetir.');}
        try{
            $r=CrmOmni::call($c,'send',CrmOmni::textRequest($conv['telefone'],$text));
            $pid=$r['messageId']??'';
            if(!CrmZapi::identifier($pid,190))throw new \RuntimeException('ID inválido.');
            $db->transBegin();
            try{
                $rt=$db->prefixTable('crm_zapi_recibos');
                $db->query("INSERT INTO `$rt` (instancia,provider_id,status_rank) VALUES (?,?,0) ON DUPLICATE KEY UPDATE status_rank=status_rank",[$c['instancia'],$pid]);
                $receipt=$db->query("SELECT status_rank FROM `$rt` WHERE instancia=? AND provider_id=? FOR UPDATE",[$c['instancia'],$pid])->getRowArray();
                $rank=(int)$receipt['status_rank'];
                $db->table('crm_mensagens')->where('id',$mid)->update(['provider_id'=>$pid,'situacao'=>CrmOmni::rankName($rank),'status_rank'=>$rank]);
                $db->table('crm_conversas')->where('id',(int)$id)->update(['ultima_mensagem'=>mb_substr($text,0,300),'atualizado_em'=>date('Y-m-d H:i:s')]);
                $this->commitOrFail($db);
                return $this->responseOK('Mensagem registrada pela Omni.',200,['situacao'=>CrmOmni::rankName($rank)]);
            }catch(Throwable $e){$db->transRollback();throw $e;}
        }catch(CrmOmniApiException $e){
            if($e->reason==='CHANNEL_DISCONNECTED'||$e->httpStatus===401)
                $db->table('crm_zapi_config')->where('id',1)->where('provedor','omni')->where('instancia',$c['instancia'])->update(['conectado'=>0]);
            if($e->rejected()){
                $db->table('crm_mensagens')->where('id',$mid)->where('situacao','pendente')->update(['situacao'=>'falhou','status_rank'=>2]);
                return $this->responseOK($e->getMessage(),202,['situacao'=>'falhou']);
            }
            $db->table('crm_mensagens')->where('id',$mid)->where('situacao','pendente')->update(['situacao'=>'incerto']);
            return $this->responseOK('Envio sem confirmação. Não repita automaticamente; confira antes.',202,['situacao'=>'incerto']);
        }catch(Throwable $e){
            $db->table('crm_mensagens')->where('id',$mid)->where('situacao','pendente')->update(['situacao'=>'incerto']);
            return $this->responseOK('Envio sem confirmação. Não repita automaticamente; confira antes.',202,['situacao'=>'incerto']);
        }
    }
}
