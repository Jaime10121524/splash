<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/Libraries/CrmLeadRules.php';

use App\Libraries\CrmLeadRules as Rules;

function same(mixed $actual,mixed $expected,string $label):void {
    if($actual!==$expected)throw new RuntimeException($label.': '.var_export($actual,true));
}
same(Rules::phone('(98) 99999-1234'),'5598999991234','Telefone nacional');
same(Rules::phone('5598999991234'),'5598999991234','Telefone normalizado');
same(Rules::phone('+1 (212) 555-0123'),'12125550123','Telefone internacional');
same(Rules::phone('abc'),null,'Telefone inválido');
same(Rules::phone('123'),null,'Telefone curto');
same(Rules::phone('1234567890<script>'),null,'Caractere inválido');
same(Rules::phone(['5598999991234']),null,'Tipo inválido');
$clean=Rules::validate(['nome'=>'  Ana  ','telefone'=>'(98) 99999-1234','origem'=>' Facebook ','observacoes'=>'  ','responsavel_usuario_id'=>999,'versao'=>999]);
same($clean,['nome'=>'Ana','telefone'=>'5598999991234','etapa'=>'novo','origem'=>'Facebook','observacoes'=>null],'Normalização e campos permitidos');
foreach ([
    ['nome'=>'','telefone'=>'(98) 99999-1234'],
    ['nome'=>'Ana','telefone'=>'12'],
    ['nome'=>'Ana','telefone'=>'(98) 99999-1234','etapa'=>'inventada'],
    ['nome'=>'Ana','telefone'=>'(98) 99999-1234','observacoes'=>str_repeat('x',3001)],
    ['nome'=>'Ana','telefone'=>'(98) 99999-1234','origem'=>['x']],
] as $invalid) {
    same(isset(Rules::validate($invalid)['error']),true,'Rejeita dados inválidos');
}
same(count(Rules::STAGES),8,'Etapas suportadas');
echo "OK: validação e normalização de leads CRM.\n";
