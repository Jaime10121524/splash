<?php
declare(strict_types=1);
namespace App\Libraries;

final class CrmOmniApiException extends \RuntimeException
{
    public function __construct(public readonly int $httpStatus,public readonly string $reason)
    {
        parent::__construct(match(true){
            $reason==='NEED_SIGN_ZAPI'=>'A assinatura do canal não está ativa. Confira o período de teste no painel Omni.',
            $reason==='CHANNEL_DISCONNECTED'=>'WhatsApp desconectado. Verifique a conexão.',
            $reason==='channel_type_not_enabled'=>'O WhatsApp Web não está habilitado neste workspace Omni.',
            $httpStatus===401=>'Chave secreta Omni inválida, expirada ou revogada.',
            $httpStatus===403=>'A chave não tem permissão para esta operação ou canal.',
            $httpStatus===404=>'Canal ou webhook não encontrado na Omni. Confira o ID.',
            $httpStatus===429=>'Limite temporário da Omni. Aguarde antes de tentar novamente.',
            $httpStatus===400||$httpStatus===422=>'A Omni recusou a operação. Confira o canal e a configuração.',
            default=>'Não foi possível confirmar a operação na Omni.',
        });
    }
    public function rejected():bool{return in_array($this->httpStatus,[400,401,403,404,409,422,429],true);}
}
