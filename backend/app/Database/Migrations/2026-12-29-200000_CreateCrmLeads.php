<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateCrmLeads extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type'=>'INT', 'unsigned'=>true, 'auto_increment'=>true],
            'nome' => ['type'=>'VARCHAR', 'constraint'=>150],
            'telefone' => ['type'=>'VARCHAR', 'constraint'=>16],
            'etapa' => ['type'=>'VARCHAR', 'constraint'=>32, 'default'=>'novo'],
            'origem' => ['type'=>'VARCHAR', 'constraint'=>100, 'null'=>true],
            'observacoes' => ['type'=>'TEXT', 'null'=>true],
            'responsavel_usuario_id' => ['type'=>'INT', 'unsigned'=>true],
            'versao' => ['type'=>'INT', 'unsigned'=>true, 'default'=>1],
            'criado_em' => ['type'=>'DATETIME'],
            'atualizado_em' => ['type'=>'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('telefone');
        $this->forge->addKey(['responsavel_usuario_id', 'etapa', 'atualizado_em']);
        $this->forge->addKey(['etapa','atualizado_em']);
        $this->forge->createTable('crm_leads', true, ['ENGINE'=>'InnoDB']);

        $this->forge->addField([
            'id' => ['type'=>'INT','unsigned'=>true,'auto_increment'=>true],
            'lead_id' => ['type'=>'INT','unsigned'=>true],
            'usuario_id' => ['type'=>'INT','unsigned'=>true],
            'acao' => ['type'=>'VARCHAR','constraint'=>20],
            'etapa_anterior' => ['type'=>'VARCHAR','constraint'=>32,'null'=>true],
            'etapa_nova' => ['type'=>'VARCHAR','constraint'=>32],
            'criado_em' => ['type'=>'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['lead_id','id']);
        $this->forge->addForeignKey('lead_id','crm_leads','id','RESTRICT','RESTRICT');
        $this->forge->createTable('crm_lead_eventos', true, ['ENGINE'=>'InnoDB']);
    }

    public function down()
    {
        $this->forge->dropTable('crm_lead_eventos', true);
        $this->forge->dropTable('crm_leads', true);
    }
}
