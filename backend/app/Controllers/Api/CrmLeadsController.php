<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Libraries\CrmLeadRules;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/** CRM isolado das tabelas comerciais. A integração das entidades ocorre em etapa própria. */
class CrmLeadsController extends CommercialBaseController
{
    private function scope($builder)
    {
        $user=auth('session')->user();
        // Privacidade conservadora: só o administrador vê toda a carteira.
        // Operadores e corretores veem apenas os leads que lhes pertencem.
        if (!$user->inGroup('admin')) $builder->where('responsavel_usuario_id',(int)$user->id);
        return $builder;
    }

    public function index(): ResponseInterface
    {
        if ($denied=$this->authorizeOperations()) return $denied;
        $q=trim((string)$this->request->getGet('q'));
        $stage=(string)$this->request->getGet('etapa');
        if (mb_strlen($q)>120 || ($stage!==''&&!in_array($stage,CrmLeadRules::STAGES,true))) return $this->errorResponse(422,'Filtro inválido.');
        $page=max(1,min(100000,(int)($this->request->getGet('page')?:1)));
        $limit=max(1,min(100,(int)($this->request->getGet('limit')?:30)));
        try {
            $db=db_connect();
            $counts=array_fill_keys(CrmLeadRules::STAGES,0);
            $group=$this->scope($db->table('crm_leads'))->select('etapa, COUNT(*) AS quantidade')->groupBy('etapa')->get()->getResultArray();
            foreach($group as $row) if(array_key_exists($row['etapa'],$counts)) $counts[$row['etapa']]=(int)$row['quantidade'];
            $builder=$this->scope($db->table('crm_leads'));
            if ($stage!=='') $builder->where('etapa',$stage);
            if ($q!=='') {
                $digits=preg_replace('/\D/','',$q);
                $builder->groupStart()->like('nome',$q,'after');
                if(strlen($digits)>=2) {
                    $builder->orLike('telefone',$digits,'after');
                    if (!str_starts_with($digits,'55')) $builder->orLike('telefone','55'.$digits,'after');
                }
                $builder->groupEnd();
            }
            $total=$builder->countAllResults(false);
            $rows=$builder->select('id,nome,telefone,etapa,origem,responsavel_usuario_id,versao,criado_em,atualizado_em')
                ->orderBy('atualizado_em','DESC')->orderBy('id','DESC')->limit($limit,($page-1)*$limit)->get()->getResultArray();
            return $this->response->setJSON(['leads'=>$rows,'total'=>(int)$total,'page'=>$page,'limit'=>$limit,'counts'=>$counts])
                ->setHeader('Cache-Control','no-store');
        } catch(Throwable $e) {return $this->unexpected($e,'consulta CRM');}
    }

    public function show(int|string $id): ResponseInterface
    {
        if ($denied=$this->authorizeOperations()) return $denied;
        try {
            $db=db_connect();
            $lead=$this->scope($db->table('crm_leads'))->where('id',(int)$id)->get()->getRowArray();
            if(!$lead)return $this->errorResponse(404,'Lead não encontrado.');
            $events=$db->table('crm_lead_eventos')->where('lead_id',(int)$id)->orderBy('id','DESC')->limit(50)->get()->getResultArray();
            return $this->response->setJSON(['lead'=>$lead,'eventos'=>$events])->setHeader('Cache-Control','no-store');
        } catch(Throwable $e) {return $this->unexpected($e,'detalhe CRM');}
    }

    public function create(): ResponseInterface
    {
        if ($denied=$this->authorizeOperations()) return $denied;
        $clean=CrmLeadRules::validate($this->jsonPayload());
        if(isset($clean['error']))return $this->errorResponse(422,$clean['error']);
        $db=db_connect();
        $db->transBegin();
        try {
            if($db->table('crm_leads')->where('telefone',$clean['telefone'])->countAllResults()) {
                $db->transRollback();
                return $this->errorResponse(409,'Telefone já cadastrado. Consulte a carteira ou o administrador.');
            }
            $now=date('Y-m-d H:i:s');
            $uid=(int)auth('session')->user()->id;
            if(!$db->table('crm_leads')->insert([...$clean,'responsavel_usuario_id'=>$uid,'versao'=>1,'criado_em'=>$now,'atualizado_em'=>$now]))throw new \RuntimeException('Falha na inclusão.');
            $id=(int)$db->insertID();
            $this->event($db,$id,$uid,'criado',null,$clean['etapa'],$now);
            $this->commitOrFail($db);
            return $this->responseOK('Lead cadastrado.',201,['lead_id'=>$id]);
        } catch(Throwable $e) {
            $db->transRollback();
            if((int)$e->getCode()===1062)return $this->errorResponse(409,'Telefone já cadastrado. Consulte a carteira ou o administrador.');
            return $this->unexpected($e,'cadastro CRM');
        }
    }

    public function update(int|string $id): ResponseInterface
    {
        if ($denied=$this->authorizeOperations()) return $denied;
        $input=$this->jsonPayload();
        $version=filter_var($input['versao']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($version===false)return $this->errorResponse(422,'Versão inválida. Reabra o lead.');
        $db=db_connect();
        $db->transBegin();
        try {
            $old=$this->scope($db->table('crm_leads'))->where('id',(int)$id)->get()->getRowArray();
            if(!$old){$db->transRollback();return $this->errorResponse(404,'Lead não encontrado.');}
            if((int)$old['versao']!==$version){$db->transRollback();return $this->errorResponse(409,'Lead alterado por outro atendente. Reabra antes de salvar.');}
            $clean=CrmLeadRules::validate(array_replace([...$old,'telefone'=>'+'.$old['telefone']],array_intersect_key($input,array_flip(['nome','telefone','etapa','origem','observacoes']))));
            // Telefones internacionais armazenados sem + continuam editáveis e normalizados.
            if(isset($clean['error'])){$db->transRollback();return $this->errorResponse(422,$clean['error']);}
            if($db->table('crm_leads')->where('telefone',$clean['telefone'])->where('id !=',(int)$id)->countAllResults()){
                $db->transRollback();return $this->errorResponse(409,'Telefone já cadastrado. Consulte a carteira ou o administrador.');
            }
            $now=date('Y-m-d H:i:s');
            if(!$this->scope($db->table('crm_leads'))->where('id',(int)$id)->where('versao',$version)->update([...$clean,'versao'=>$version+1,'atualizado_em'=>$now]))throw new \RuntimeException('Falha na atualização.');
            if($db->affectedRows()!==1){$db->transRollback();return $this->errorResponse(409,'Lead alterado por outro atendente. Reabra antes de salvar.');}
            $this->event($db,(int)$id,(int)auth('session')->user()->id,$old['etapa']===$clean['etapa']?'editado':'etapa',$old['etapa'],$clean['etapa'],$now);
            $this->commitOrFail($db);
            return $this->responseOK('Lead atualizado.',200,['lead_id'=>(int)$id]);
        }catch(Throwable $e){
            $db->transRollback();
            if((int)$e->getCode()===1062)return $this->errorResponse(409,'Telefone já cadastrado. Consulte a carteira ou o administrador.');
            return $this->unexpected($e,'atualização CRM');
        }
    }

    private function event($db,int $id,int $uid,string $action,?string $before,string $after,string $now):void
    {
        if(!$db->table('crm_lead_eventos')->insert(['lead_id'=>$id,'usuario_id'=>$uid,'acao'=>$action,'etapa_anterior'=>$before,'etapa_nova'=>$after,'criado_em'=>$now]))throw new \RuntimeException('Falha no histórico CRM.');
    }
}
