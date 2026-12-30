# Splash CRM — etapa 2: caixa de entrada e conexão Z-API

> **Atualização posterior:** o CRM passou a usar a Z-API Omni. Siga [CRM_WEB_OMNI.md](CRM_WEB_OMNI.md) para as credenciais e os comandos atuais. Os passos da antiga Z-API abaixo são mantidos apenas como histórico da etapa 2.

Branch de desenvolvimento: `feature/splash-crm`. Mantém o aplicativo Splash Gestão e o CRM separados na interface, com o mesmo backend e sessão Shield. Não modifica o ambiente de produção.

## Atualização local (PowerShell)

Pare o frontend e o backend antes de atualizar. Na cópia de trabalho do CRM:

```powershell
Set-Location "D:\Ahritech\Sistemas\Web\splash-crm"
git status --short
git fetch origin
git switch --detach origin/feature/splash-crm
Set-Location backend
# Guarde a chave com o .env privado, também em backup; não a substitua.
if (-not (Select-String -Path .env -Pattern '^\s*CRM_ZAPI_ENCRYPTION_KEY\s*=' -Quiet)) {
    $key = & "C:\xampp\php\php.exe" -r "echo bin2hex(random_bytes(32));"
    Add-Content -Path .env -Value ("`r`nCRM_ZAPI_ENCRYPTION_KEY = " + $key)
}
php spark migrate
php spark serve --host 127.0.0.1 --port 8080
```

Não force o checkout se existirem alterações locais conflitantes. O comando de migração exige uma base de testes já configurada no `.env`; jamais aponte para produção para testar. Em outro terminal:

```powershell
Set-Location "D:\Ahritech\Sistemas\Web\splash-crm\crm-web"
npm install
npm run dev
```

Abra o endereço exibido pelo Vite com `/crm/`. A chave deve ter 64 caracteres hexadecimais. Tokens e segredo de webhook são criptografados em repouso (AES-256-GCM); não coloque a chave no Git, não compartilhe o .env e proteja os backups. Requer PHP com OpenSSL, cURL, mbstring e MySQL/MariaDB.

## Conectar a uma instância de teste

1. Em **Conversas → Conexão**, um administrador cadastra ID da instância, token e Client-Token fornecidos pela Z-API. Não é necessário informar domínio público para gerar QR Code e verificar a conexão.
2. Gere o QR Code e escaneie com o WhatsApp em Aparelhos conectados. O QR é renovado por até três tentativas. Verifique a conexão; somente uma instância de teste autorizada deve ser usada no desenvolvimento.
3. Para receber callbacks reais, configure o domínio HTTPS do backend, publicado com estas rotas. Registrar webhooks substitui as URLs anteriores desses quatro eventos na instância: faça somente em instância de teste até a implantação aprovada. Não use localhost ou domínio de produção ainda sem esta versão. Configure o servidor para não registrar o caminho secreto do webhook em logs de acesso, nem os corpos das mensagens.
4. Em Conversas, assuma um atendimento sem responsável. Ao assumir, o contato é associado a um lead por telefone ou um lead é criado. Também é possível abrir uma conversa autorizada manualmente. Conversas próprias e não atribuídas são visíveis de acordo com o papel; administradores veem todas. Leia as regras de consentimento antes de enviar.

## Escopo

- Seletor React reutilizável, com teclado, foco, posicionamento adaptativo e opção selecionada.
- Histórico paginado, fila sem responsável, marcação de leitura local, busca e envio manual de texto via Z-API; status de envio, entrega, leitura. Atualizações por consulta periódica, não por WebSocket.
- Webhooks validados por segredo aleatório e instância, IDs únicos para callbacks e solicitação de envio, gravação de intenção antes da chamada externa. Resposta incerta não é reenviada automaticamente.
- Somente conversas individuais: grupos, broadcasts e mensagens enviadas fora do CRM não são importados. Sem importação do histórico antigo. Mídias recebidas são identificadas, mas não exibidas ou enviadas nessa etapa.
- Não inclui robô, transferências entre atendentes, integração de agendamento/voucher/venda, disparos automáticos ou aplicativo nativo.

## Validação

```
cd crm-web
npm test
npm run test:e2e
cd ..
php backend/tests/crm_lead_rules_smoke.php
php backend/tests/crm_zapi_smoke.php
```

Teste de navegador usa respostas simuladas, inclusive QR (imagem de teste), conexão, recebimento e envio. Teste de PHP cobre validação de callbacks, status e criptografia. A conexão real, migração MySQL/MariaDB e entrega de mensagens reais devem ser verificadas em ambiente de homologação antes de uso operacional.
