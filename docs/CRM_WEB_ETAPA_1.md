# Splash CRM — Etapa 1: base web mobile-first

## Entrega
- SPA React + Vite independente, mobile-first, rota de publicação `/crm/`.
- Sessão e CSRF do CodeIgniter Shield existente, sem armazenamento de senha/token no navegador.
- Painel, funil, busca paginada, novo lead, edição, histórico de alteração de etapa e controle de versão contra sobrescrita.
- Tabelas novas `crm_leads` e `crm_lead_eventos`; não alteram as tabelas/clientes, visitas, vendas ou financeiro existentes.
- Leads não são ainda um cadastro oficial de clientes. Etapas como agendado/venda são classificações manuais do funil nesta fase, não geram operação no Splash.
- Admin vê toda a carteira; operador, gerente e corretor com acesso operacional veem sua própria carteira. Vendedor/restrito sem acesso ao CRM. Distribuição/transferência e permissão fina serão implementadas com a caixa de entrada.

## Desenvolvimento local (sem produção)
1. Em uma cópia de desenvolvimento do repositório, configure a base de testes e o backend atual do Splash (PHP 8.2+, Composer, MySQL).
2. Faça backup antes de migrations; não aponte o ambiente de desenvolvimento para a base de produção.
3. Na pasta `backend`, execute `php spark migrate` somente na base de desenvolvimento. Inicie `php spark serve --host 127.0.0.1 --port 8080`.
4. Em outra janela, na pasta `crm-web`, execute `npm ci` e `npm run dev`.
5. Acesse `http://127.0.0.1:5174/crm/`. As chamadas `/api` são encaminhadas ao backend em 8080. É o mesmo login do Splash, sem conta adicional.

## Testes
- `cd crm-web; npm test`: funções de domínio web.
- `npm run build`: build separado. Não altera `frontend/dist`.
- `npx playwright install chromium --only-shell`, depois `npm run test:e2e`: navegador real, API simulada isolada. Login, CSRF, cadastro, busca, edição, funil, duplicidade, logout, desktop e mobile.
- `php backend/tests/crm_lead_rules_smoke.php`: regras de validação do backend.
- Workflow `crm-checks.yml` executa as verificações na branch e nos PRs pertinentes.
- Antes da implantação real ainda é necessário o teste de integração do CodeIgniter/MySQL e das migrations em uma base de homologação. Os testes de navegador simulam o transporte da API e não substituem esse teste.

## Publicação (somente após homologação)
`npm run build` gera `crm-web/dist/`. Publicar seu conteúdo em uma pasta `crm/` sob o document root HTTPS do site Splash, mantendo `/api` no mesmo domínio e encaminhado ao backend existente. Conferir regras .htaccess para arquivos estáticos da pasta CRM e para a API, e cabeçalhos de sessão. Nunca expor o backend privado, `.env`, vendor, logs ou dumps; não modificar o pacote atual de produção nesta etapa.

## Próximos marcos
1. **Etapa 2 — inbox e Z-API:** conexão e QR Code no CRM, webhooks autenticados, deduplicação, persistência de mensagens, áudio/mídia seguros, fila de envio, status de entrega, alertas de desconexão e atendimento manual.
2. **Etapa 3 — integração comercial:** vincular contatos do CRM a clientes existentes, validar escopo de corretor; agendar/reagendar e emitir vouchers pelo fluxo oficial já existente; refletir comparecimento/venda. Nenhuma duplicação das regras existentes.
3. **Etapa 4 — robô sem IA:** estados determinísticos, palavras-chave/menu, pausa/transferência, distribuição, registros de execução.
4. **Etapa 5 — automações e campanhas:** jornada configurável até sete dias, data da visita e condições de parada; opt-in e descadastro, segmentação, variantes A/B, limites operacionais, horários, fila idempotente e relatórios. Não tentar contornar bloqueios ou políticas do canal.
5. **Etapa 6 — operação:** testes de integração e carga, validação do ambiente de homologação, segurança/backups, implantação controlada.
6. **Etapa posterior:** aplicativo React Native + Expo, reutilizando a API (sem reescrever a plataforma web).

Não requer IA, n8n, Typebot, VPS ou credenciais Z-API nesta etapa. Nenhuma automação real está ativa.
