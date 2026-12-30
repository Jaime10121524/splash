<?php
declare(strict_types=1);
namespace App\Libraries;

final class CrmOmniApiException extends \RuntimeException
{
    // Only recognized provider messages/codes are translated. Never echo an arbitrary
    // HTTP response: it might contain a private webhook URL, a key or customer data.
    private const REASONS=[
        'NEED_SIGN_ZAPI'=>'A assinatura do canal não está ativa. Confira o período de teste no painel Omni.',
        'CHANNEL_DISCONNECTED'=>'WhatsApp desconectado. Verifique a conexão.',
        'channel_type_not_enabled'=>'O WhatsApp Web não está habilitado neste workspace Omni.',
        'Webhook management requires an active workspace'=>'O workspace Omni precisa estar ativo para gerenciar webhooks. Confira Administração > Assinatura e o período de teste.',
        'Invalid webhook URL: use an absolute http or https URL up to 2048 characters'=>'A Omni não aceitou o formato do endereço do webhook. Confira o domínio HTTPS salvo.',
        'Webhook URL not allowed: the host must resolve only to public addresses'=>'A Omni não conseguiu validar o domínio como público. Confira se o túnel está ativo, se o endereço está atualizado e se o DNS já propagou.',
        'Could not verify the webhook URL now, try again'=>'A Omni não conseguiu verificar o DNS do domínio agora. Aguarde e tente novamente.',
        'URL is required'=>'A Omni não recebeu a URL do webhook.',
        'At least one event is required'=>'A Omni exige pelo menos um evento de webhook.',
        'Events cannot be empty when provided'=>'A Omni não aceitou a lista vazia de eventos do webhook.',
        'events contains an unknown or empty event name'=>'A Omni rejeitou um dos tipos de evento solicitados.',
        'Header name is required for CUSTOM_HEADER auth type'=>'A Omni exige um nome para o cabeçalho de autenticação personalizado.',
        'Credentials are required when auth type is not NONE'=>'A Omni exige credenciais para o tipo de autenticação informado.',
    ];

    public static function fromResponse(int $status,mixed $response,string $operation):self
    {
        $data=is_array($response)?$response:[];
        $error=$data['error']??null;
        $nested=is_array($error)?$error:[];
        $first=$nested['errors'][0]??null;
        $first=is_array($first)?$first:[];
        $candidates=[$data['subCode']??null,$first['name']??null,$first['message']??null,
            $error,$nested['message']??null,$data['message']??null,$data['code']??null];
        foreach($candidates as $candidate){
            if(!is_string($candidate))continue;
            foreach(array_keys(self::REASONS) as $known){
                if(strcasecmp(trim($candidate),$known)===0)return new self($status,$known,$operation);
            }
        }
        return new self($status,'',$operation);
    }

    public function __construct(public readonly int $httpStatus,public readonly string $reason,string $operation='')
    {
        $message=self::REASONS[$reason]??match(true){
            $httpStatus===401=>'Chave secreta Omni inválida, expirada ou revogada.',
            $httpStatus===403=>'A chave não tem permissão para esta operação ou canal.',
            $httpStatus===404=>'Canal ou webhook não encontrado na Omni. Confira o ID.',
            $httpStatus===409=>'A Omni informou um conflito na configuração.',
            $httpStatus===429=>'Limite temporário da Omni. Aguarde antes de tentar novamente.',
            $httpStatus===400||$httpStatus===422=>'A Omni recusou a solicitação sem um motivo reconhecido. Confira o domínio, o workspace e a configuração.',
            default=>'Não foi possível confirmar a operação na Omni.',
        };
        $stage=match($operation){
            'status'=>'consultar conexão',
            'list_webhooks'=>'listar webhooks',
            'create_webhook'=>'criar webhook',
            'update_webhook'=>'atualizar webhook',
            default=>'',
        };
        if($stage!=='')$message.=' (Etapa: '.$stage.'; HTTP '.$httpStatus.').';
        parent::__construct($message);
    }
    public function rejected():bool{return in_array($this->httpStatus,[400,401,403,404,409,422,429],true);}
}
