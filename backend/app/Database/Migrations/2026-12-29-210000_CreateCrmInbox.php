<?php
declare(strict_types=1);
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;

final class CreateCrmInbox extends Migration
{
    public function up()
    {
        $id=['type'=>'INT','unsigned'=>true,'auto_increment'=>true];
        $int=['type'=>'INT','unsigned'=>true];
        $date=['type'=>'DATETIME'];
        $str=static fn(int $len,bool $nullable=false)=>['type'=>'VARCHAR','constraint'=>$len,'null'=>$nullable];
        $this->forge->addField([
            'id'=>['type'=>'INT','unsigned'=>true],
            'instancia'=>$str(128),'credenciais'=>['type'=>'TEXT'],
            'base_publica'=>$str(250,true),'conectado'=>['type'=>'TINYINT','default'=>0],
            'webhooks_configurados'=>['type'=>'TINYINT','default'=>0],
            'atualizado_em'=>$date,
        ]);
        $this->forge->addKey('id',true);
        $this->forge->createTable('crm_zapi_config',true,['ENGINE'=>'InnoDB']);
        $this->forge->addField([
            'id'=>$id,'instancia'=>$str(128),'telefone'=>$str(16),'nome'=>$str(150),
            'responsavel_usuario_id'=>[...$int,'null'=>true],'lead_id'=>[...$int,'null'=>true],
            'nao_lidas'=>[...$int,'default'=>0],'ultima_mensagem'=>$str(300,true),
            'atualizado_em'=>$date,'criado_em'=>$date,
        ]);
        $this->forge->addKey('id',true);
        $this->forge->addUniqueKey(['instancia','telefone']);
        $this->forge->addKey(['responsavel_usuario_id','atualizado_em']);
        $this->forge->createTable('crm_conversas',true,['ENGINE'=>'InnoDB']);
        $this->forge->addField([
            'id'=>$id,'conversa_id'=>$int,'instancia'=>$str(128),'provider_id'=>$str(190,true),
            'request_id'=>$str(64,true),'autor_usuario_id'=>[...$int,'null'=>true],
            'direcao'=>$str(12),'tipo'=>$str(24),'texto'=>['type'=>'TEXT'],
            'situacao'=>$str(20),'status_rank'=>[...$int,'default'=>0],
            'criado_em'=>$date,
        ]);
        $this->forge->addKey('id',true);
        $this->forge->addUniqueKey(['instancia','provider_id']);
        $this->forge->addUniqueKey('request_id');
        $this->forge->addKey(['conversa_id','id']);
        $this->forge->addForeignKey('conversa_id','crm_conversas','id','RESTRICT','RESTRICT');
        $this->forge->createTable('crm_mensagens',true,['ENGINE'=>'InnoDB']);
        $this->forge->addField([
            'id'=>$id,'instancia'=>$str(128),'provider_id'=>$str(190),
            'status_rank'=>$int,
        ]);
        $this->forge->addKey('id',true);
        $this->forge->addUniqueKey(['instancia','provider_id']);
        $this->forge->createTable('crm_zapi_recibos',true,['ENGINE'=>'InnoDB']);
    }
    public function down()
    {
        foreach(['crm_zapi_recibos','crm_mensagens','crm_conversas','crm_zapi_config'] as $t)$this->forge->dropTable($t,true);
    }
}
