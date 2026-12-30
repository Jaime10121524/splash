<?php
declare(strict_types=1);
namespace App\Libraries;

final class CrmInbox
{
    // DB-level uniqueness is authoritative; row locking serializes callbacks of a chat.
    public static function conversation($db,string $inst,string $phone,string $name,?array $lead=null):array
    {
        $t=$db->prefixTable('crm_conversas');$now=date('Y-m-d H:i:s');
        $db->query("INSERT INTO `$t` (instancia,telefone,nome,responsavel_usuario_id,lead_id,nao_lidas,criado_em,atualizado_em) VALUES (?,?,?,?,?,0,?,?) ON DUPLICATE KEY UPDATE id=id",[$inst,$phone,$lead['nome']??$name,$lead['responsavel_usuario_id']??null,$lead['id']??null,$now,$now]);
        return $db->query("SELECT * FROM `$t` WHERE instancia=? AND telefone=? FOR UPDATE",[$inst,$phone])->getRowArray();
    }
    public static function received($db,array $config,array $message):void
    {
        $inst=$config['instancia'];$phone=$message['telefone'];
        $db->transBegin();
        try{
            $lead=$db->table('crm_leads')->where('telefone',$phone)->get()->getRowArray();
            $conv=self::conversation($db,$inst,$phone,$message['nome'],$lead);
            if($db->table('crm_mensagens')->where('instancia',$inst)->where('provider_id',$message['provider_id'])->countAllResults()){
                $db->transCommit();return;
            }
            $now=date('Y-m-d H:i:s');
            if(!$db->table('crm_mensagens')->insert(['conversa_id'=>$conv['id'],'instancia'=>$inst,'provider_id'=>$message['provider_id'],'direcao'=>'entrada','tipo'=>$message['tipo'],'texto'=>$message['texto'],'situacao'=>'recebido','criado_em'=>$now]))throw new \RuntimeException('Falha ao gravar.');
            if(!$db->table('crm_conversas')->where('id',$conv['id'])->set('nao_lidas','nao_lidas+1',false)->update(['ultima_mensagem'=>mb_substr($message['texto'],0,300),'atualizado_em'=>$now]))throw new \RuntimeException('Falha ao atualizar.');
            if(!$db->transStatus())throw new \RuntimeException('Falha na transação.');
            $db->transCommit();
        }catch(\Throwable $e){$db->transRollback();throw $e;}
    }
    public static function status($db,string $inst,string $id,int $rank):void
    {
        if(!$rank||!CrmZapi::identifier($id,190))return;
        $table=$db->prefixTable('crm_zapi_recibos');
        $db->transBegin();
        try{
            $db->query("INSERT INTO `$table` (instancia,provider_id,status_rank) VALUES (?,?,?) ON DUPLICATE KEY UPDATE status_rank=GREATEST(status_rank,VALUES(status_rank))",[$inst,$id,$rank]);
            $db->table('crm_mensagens')->where('instancia',$inst)->where('provider_id',$id)->where('direcao','saida')->where('status_rank <',$rank)->update(['situacao'=>CrmZapi::rankName($rank),'status_rank'=>$rank]);
            if(!$db->transStatus())throw new \RuntimeException('Falha no recibo.');
            $db->transCommit();
        }catch(\Throwable $e){$db->transRollback();throw $e;}
    }
}
