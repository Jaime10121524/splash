# Splash CRM — integração Z-API Omni

## Atualização local

Pare o backend e o frontend. A branch permanece `feature/splash-crm`. Não altere produção.

```powershell
cd D:\Ahritech\Sistemas\Web\splash-crm
git status --short
git fetch origin
git switch --detach origin/feature/splash-crm
if ($LASTEXITCODE -ne 0) { throw "Não foi possível atualizar a branch" }
cd backend
php spark migrate
if ($LASTEXITCODE -ne 0) { throw "Falha na migração" }
php spark serve --host 127.0.0.1 --port 8080
```

Em outro terminal:

```powershell
cd D:\Ahritech\Sistemas\Web\splash-crm\crm-web
npm run dev
```

Abra http://localhost:5174/crm/. Não substitua a chave `CRM_ZAPI_ENCRYPTION_KEY` já gravada no `.env` privado. Caso ainda não a tenha, gere uma única vez como indicado no documento da etapa 2. Use PHP com OpenSSL, cURL, mbstring e zlib. Não execute a migração em uma base de produção para testar.

## Configurar a Omni

Convém criar uma chave adicional e restrita ao canal Splash, sem regenerar a chave principal da conta. Em API e credenciais → Chaves de API → Criar chave, nomeie como Splash CRM, restrinja ao canal splash e conceda os escopos `channels:read`, `channels:write`, `messages:send`, `webhooks:read` e `webhooks:write` (nomes podem ser exibidos traduzidos). A Secret Key é mostrada por inteiro só na criação; guarde-a de forma privada. O CRM não exige Public Key ou token de canal.

1. No painel Conexões da Omni, copie o **id** do canal WhatsApp Web splash. Não use o **token**.
2. No CRM, em Conversas → Conexão, preencha ID do canal e Chave secreta (API Key), começando por `sk_`. Clique em Salvar configuração. O backend consulta o status do canal para validar a chave e o acesso.
3. Em desenvolvimento local, deixe o domínio HTTPS vazio. Gere o QR Code diretamente na interface do CRM, escaneie com o WhatsApp do número de teste e clique em Verificar conexão. Se o canal estiver conectado, a Omni não precisa retornar outro QR Code. O período de teste ou assinatura do canal precisa estar ativo. Não é necessário contratar outro serviço para esse teste.
4. Após implantar o backend com HTTPS e domínio público (ou iniciar o túnel temporário abaixo), preencha apenas o domínio (sem /crm, /api, caminho ou localhost). Salve novamente; deixe a chave secreta vazia para manter a já cadastrada. Clique em Registrar webhooks. O CRM cria ou atualiza exclusivamente seu webhook identificado; não modifica os demais webhooks da conta.
5. Valide as respostas de contatos autorizados, a entrega e a leitura antes de utilizar operacionalmente.

**Nunca envie chaves por chat, Git, prints ou logs.** Chaves não são retornadas pelo backend. Proteja a chave de criptografia e guarde os backups.

## Receber respostas no PC sem contratar hospedagem (somente desenvolvimento)

Mantenha o backend na porta 8080 e o CRM na porta 5174 em execução. Em outro PowerShell:

```powershell
cd D:\Ahritech\Sistemas\Web\splash-crm
git status --short
git fetch origin
git switch --detach origin/feature/splash-crm
if ($LASTEXITCODE -ne 0) { throw "Não foi possível atualizar a branch" }
node .\crm-web\scripts\omni-webhook-relay.mjs
```

O receptor da porta 8788 só encaminha POSTs na rota exata do webhook com os cabeçalhos de assinatura, idempotência e entrega. O backend continua responsável por verificar a assinatura HMAC, a validade do evento e deduplicar as mensagens. Nenhuma outra rota do PHP ou do CRM é publicada. Não exponha diretamente as portas 8080, 5174 ou do banco.

Em um PowerShell separado, instale o cloudflared uma vez pelo gerenciador WinGet:

```powershell
winget install --id Cloudflare.cloudflared -e
```

Reabra o PowerShell depois da instalação e execute:

```powershell
cloudflared tunnel --url http://127.0.0.1:8788
```

Copie o domínio HTTPS temporário `*.trycloudflare.com` mostrado no terminal. Na tela Conexão WhatsApp do CRM, mantenha o canal existente, deixe a chave secreta vazia para preservá-la e preencha somente esse domínio no campo Domínio HTTPS do backend. Salve e clique em Registrar webhooks. Envie uma nova mensagem de outro número para verificar a entrega real na aba Conversas. O terminal do receptor informa apenas o status HTTP dos eventos encaminhados.

- A raiz do domínio retorna 404 por design. Não é uma hospedagem do site.
- Mantenha os processos e o computador ativos enquanto desenvolve. Se reiniciar o túnel e o URL mudar, salve o novo domínio e registre os webhooks novamente.
- O túnel rápido não tem garantia de disponibilidade e não é adequado para operação de produção. Para uso contínuo, implante o backend e o processamento de automações com HTTPS estável.
- Documentação: https://developers.cloudflare.com/tunnel/get-started/quick-tunnels/ e https://developers.cloudflare.com/tunnel/downloads/

## Alterações técnicas

- O campo interno `instancia` continua armazenando o ID do canal para preservar a estrutura de dados. A migração marca as configurações existentes como legado e não apaga leads, mensagens, conversas ou tabelas. As credenciais antigas não são usadas na Omni; informe a chave nova. Se houver histórico de um canal diferente, suas conversas permanecem consultáveis, sem envio pelo canal novo. Não há remapeamento automático de IDs de conversas antigas.
- API nativa: `GET /v1/channels/{id}/zapi/status`, `GET /v1/channels/{id}/zapi/qr-code/image`, `POST /v1/channels/{id}/messages`, e gestão de webhooks em `/v1/channels/{id}/webhooks`.
- Autenticação Bearer exclusivamente no backend; armazenamento AES-GCM na configuração existente. QR direto pelo backend, sem SDK.
- Webhook DEFAULT: `MESSAGE_RECEIVED`, `MESSAGE_STATUS`, `MESSAGE_DELIVERY`, segredo HMAC gerado pela Omni, verificação do corpo original descompactado quando gzip, tolerância de 5 minutos, validação do canal e deduplicação transacional pelo ID da entrega e chave assinada. Processamento local não chama serviços externos durante o webhook. O status de conexão é consultado no canal, com cache de 60 segundos enquanto o CRM está aberto, além da verificação manual.
- API aceitou o envio ≠ mensagem entregue; confirmação e leitura chegam por webhook. Falhas explícitas aparecem como falha; timeout/resultado incerto não é reenviado automaticamente. IDs locais únicos evitam repetir a mesma requisição. A Secret Key não oferece idempotência de envio na API Omni.
- Somente WhatsApp Web individual e mensagens de texto neste estágio. Não há importação de histórico, envio de mídias, múltiplos canais, bot ou disparos automáticos. Mídias recebidas são identificadas. Identificadores LID sem telefone, grupos e eco de mensagens próprias são ignorados.
- A migração não altera a branch principal, produção ou a conta Omni. Não reverta a migração de configuração ativa sem backup e planejamento (a versão antiga não compreende as credenciais Omni).

## Documentação oficial consultada

- https://developer.omni.z-api.io/en/authentication
- https://developer.omni.z-api.io/en/connect/whatsapp-web
- https://developer.omni.z-api.io/en/channels/whatsapp-web-status
- https://developer.omni.z-api.io/en/messages/introduction
- https://developer.omni.z-api.io/en/webhooks/create-webhook
- https://developer.omni.z-api.io/en/webhooks/payloads
- https://developer.omni.z-api.io/en/webhooks/signature

## Validação

Testes de navegador com API simulada e testes PHP verificando as rotas e cabeçalho Bearer, corpo de texto, resposta QR, falhas explícitas vs. ambíguas, criptografia, assinatura (inclusive vetor oficial), gzip, status e identificação de mensagens de grupo. Não foram fornecidas credenciais reais; a conexão, entrega real e execução da migração no MySQL/MariaDB do usuário ainda devem ser verificadas. Não foi enviada mensagem real.
