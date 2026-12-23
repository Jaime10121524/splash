<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class ConfiguracaoVoucher extends Migration
{
    public function up()
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS configuracao_voucher (
            id TINYINT UNSIGNED NOT NULL,
            cafe_manha_ativo TINYINT(1) NOT NULL DEFAULT 0,
            cafe_manha_inicio CHAR(5) NOT NULL DEFAULT '08:00',
            cafe_manha_fim CHAR(5) NOT NULL DEFAULT '10:00',
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // Reexecução nunca reativa o café nem sobrescreve uma configuração salva.
        $this->db->query('INSERT IGNORE INTO configuracao_voucher (id) VALUES (1)');
    }

    public function down()
    {
        $this->forge->dropTable('configuracao_voucher', true);
    }
}
