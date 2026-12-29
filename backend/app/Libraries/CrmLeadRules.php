<?php

declare(strict_types=1);

namespace App\Libraries;

final class CrmLeadRules
{
    public const STAGES = ['novo','atendimento','negociacao','agendado','nao_compareceu','compareceu','venda','perdido'];

    public static function phone(mixed $input): ?string
    {
        if (!is_string($input) || strlen($input)>40 || !preg_match('/^\+?[0-9 ().-]+$/D',trim($input))) return null;
        $digits = preg_replace('/\D/','',$input);
        // Número nacional é normalizado para o DDI do clube. Internacional exige +.
        if (!str_starts_with(trim($input),'+')) {
            if (strlen($digits)===10 || strlen($digits)===11) $digits='55'.$digits;
            elseif (!str_starts_with($digits,'55') || !in_array(strlen($digits),[12,13],true)) return null;
        }
        if (!preg_match('/^[1-9][0-9]{7,14}$/D',$digits)) return null;
        return $digits;
    }

    public static function validate(array $input): array
    {
        if (!is_string($input['nome']??null) || trim($input['nome'])==='' || mb_strlen(trim($input['nome']))>150)
            return ['error'=>'Informe um nome de até 150 caracteres.'];
        $phone=self::phone($input['telefone']??null);
        if ($phone===null) return ['error'=>'Informe um telefone válido com DDD.'];
        $stage=$input['etapa']??'novo';
        if (!is_string($stage) || !in_array($stage,self::STAGES,true)) return ['error'=>'Etapa inválida.'];
        $clean=['nome'=>trim($input['nome']),'telefone'=>$phone,'etapa'=>$stage];
        foreach (['origem'=>100,'observacoes'=>3000] as $field=>$max) {
            $value=$input[$field]??null;
            if ($value!==null && (!is_string($value)||mb_strlen(trim($value))>$max)) return ['error'=>'Verifique o campo '.$field.'.'];
            $clean[$field]=$value===null||trim($value)===''?null:trim($value);
        }
        return $clean;
    }
}
