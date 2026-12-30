<?php
declare(strict_types=1);
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;

final class AdaptCrmOmni extends Migration
{
    public function up()
    {
        // Existing records are kept. Legacy credentials must never be sent to Omni.
        if (!$this->db->fieldExists('provedor', 'crm_zapi_config')) {
            $this->forge->addColumn('crm_zapi_config', [
                'provedor'=>['type'=>'VARCHAR','constraint'=>16,'default'=>'legado'],
            ]);
        }
        $this->forge->addField([
            'chave'=>['type'=>'CHAR','constraint'=>64],
            'entrega'=>['type'=>'CHAR','constraint'=>64],
            'processado'=>['type'=>'TINYINT','default'=>0],
            'criado_em'=>['type'=>'DATETIME'],
        ]);
        $this->forge->addKey('chave',true);
        $this->forge->addUniqueKey('entrega');
        $this->forge->createTable('crm_omni_entregas',true,['ENGINE'=>'InnoDB']);
    }
    public function down()
    {
        // Preserve all history and credentials. Refuse unsafe rollback of active Omni config.
        if ($this->db->table('crm_zapi_config')->where('provedor','omni')->countAllResults())
            throw new \RuntimeException('Desative a configuração Omni antes de reverter esta migração.');
        $this->forge->dropTable('crm_omni_entregas',true);
        if ($this->db->fieldExists('provedor','crm_zapi_config'))$this->forge->dropColumn('crm_zapi_config','provedor');
    }
}
