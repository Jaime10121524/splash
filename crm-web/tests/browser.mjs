/** Browser smoke tests. Simulates API responses; never contacts production. */
import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import { chromium } from "playwright";
const port = 4175;
const base = "http://127.0.0.1:" + port + "/crm/";
const server = spawn(
  process.execPath,
  [
    "node_modules/vite/bin/vite.js",
    "preview",
    "--host",
    "127.0.0.1",
    "--port",
    String(port),
    "--strictPort",
  ],
  { stdio: "ignore" },
);
let browser;
try {
  for (let attempts = 0; ; attempts++) {
    try {
      if ((await fetch(base)).ok) break;
    } catch {}
    if (attempts >= 60) throw new Error("Preview não iniciou");
    await new Promise((resolve) => setTimeout(resolve, 200));
  }
  browser = await chromium.launch({
    headless: true,
    ...(process.env.CHROMIUM_PATH
      ? { executablePath: process.env.CHROMIUM_PATH }
      : {}),
    args: ["--no-sandbox"],
  });
  const page = await browser.newPage({
    viewport: { width: 1440, height: 900 },
  });
  page.setDefaultTimeout(10000);
  const errors = [];
  page.on("pageerror", (e) => errors.push(e.message));
  let logged = false,
    leads = [];
  const csrf = { header: "X-CSRF-TOKEN", hash: "mock-csrf" };
  const user = {
    id: 1,
    username: "admin-teste",
    role: "admin",
    groups: ["admin"],
  };
  const states = () => ({
    authenticated: logged,
    user: logged ? user : null,
    csrf,
  });
  const counts = () =>
    Object.fromEntries(
      [
        "novo",
        "atendimento",
        "negociacao",
        "agendado",
        "nao_compareceu",
        "compareceu",
        "venda",
        "perdido",
      ].map((stage) => [stage, leads.filter((l) => l.etapa === stage).length]),
    );
  let channel={configurado:false,conectado:false,chave_pronta:true,webhooks_configurados:false,provedor:"omni",canal_id:"",base_publica:""};
  const conv={id:7,nome:"Cliente Teste",telefone:"5598999999999",nao_lidas:1,responsavel_usuario_id:null,ultima_mensagem:"Quero conhecer o clube"};
  const messages=[{id:1,direcao:"entrada",tipo:"texto",texto:conv.ultima_mensagem,situacao:"recebido",criado_em:"2026-12-29 12:00:00"}];
  await page.route("**/api/**", async (route) => {
    const req = route.request(),
      url = new URL(req.url()),
      path = url.pathname;
    const json = (data, status = 200) =>
      route.fulfill({
        status,
        contentType: "application/json",
        body: JSON.stringify(data),
      });
    if (path === "/api/session") return json(states());
    const isPost = req.method() === "POST";
    if (isPost && req.headers()["x-csrf-token"] !== csrf.hash)
      return json({ message: "CSRF inválido" }, 403);
    if (path === "/api/session/login") {
      logged = true;
      return json(states());
    }
    if (!logged) return json({ message: "Faça login novamente." }, 401);
    if (path === "/api/session/logout") {
      logged = false;
      return json(states());
    }
    if (path === "/api/crm/zapi") return json(channel);
    if (path === "/api/crm/zapi/config" && isPost) {
      const {canal_id,secret_key,base_publica,...extras}=req.postDataJSON();
      assert.equal(canal_id,"channel-test");assert.equal(secret_key,"sk_live_mock_test_only");assert.deepEqual(extras,{});
      channel={...channel,configurado:true,canal_id,base_publica};
      return json({message:"Configuração salva."});
    }
    if (path === "/api/crm/zapi/action/qr") return json({message:"QR Code gerado.",qr:"data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j5JkAAAAASUVORK5CYII="});
    if (path === "/api/crm/zapi/action/status") {channel.conectado=true;return json({message:"WhatsApp conectado.",conectado:true});}
    if (path === "/api/crm/zapi/action/webhooks") {channel.webhooks_configurados=true;return json({message:"Webhooks registrados."});}
    if (path === "/api/crm/conversas" && !isPost) return json({conversas:[conv],total:1,page:1});
    if (path === "/api/crm/conversas/7/mensagens") return json({conversa:conv,mensagens:messages,mais:false,canal_ativo:true,pode_enviar:!!conv.responsavel_usuario_id});
    if (path === "/api/crm/conversas/7/assumir") {conv.responsavel_usuario_id=1;conv.lead_id=1;return json({message:"Atendimento assumido."});}
    if (path === "/api/crm/conversas/7/ler") {conv.nao_lidas=0;return json({message:"Conversa atualizada."});}
    if (path === "/api/crm/conversas/7/enviar") {
      const {texto,request_id}=req.postDataJSON();
      assert.match(request_id,/^[a-f0-9-]{36}$/);
      messages.push({id:messages.length+1,direcao:"saida",tipo:"texto",texto,situacao:"entregue",criado_em:"2026-12-29 12:01:00"});
      return json({message:"Mensagem registrada pela Z-API.",situacao:"entregue"});
    }
    if (path === "/api/crm/leads" && !isPost) {
      const q = url.searchParams.get("q")?.toLowerCase() ?? "",
        etapa = url.searchParams.get("etapa") ?? "",
        page = Number(url.searchParams.get("page")),
        limit = Number(url.searchParams.get("limit"));
      const selected = leads.filter(
        (l) =>
          (!q ||
            l.nome.toLowerCase().startsWith(q) ||
            l.telefone.startsWith(q)) &&
          (!etapa || l.etapa === etapa),
      );
      return json({
        leads: selected.slice((page - 1) * limit, page * limit),
        total: selected.length,
        page,
        limit,
        counts: counts(),
      });
    }
    if (path === "/api/crm/leads" && isPost) {
      const data = req.postDataJSON();
      const phone = data.telefone.replace(/\D/g, "");
      const normalized = phone.length === 11 ? "55" + phone : phone;
      if (leads.some((l) => l.telefone === normalized))
        return json({ message: "Telefone já cadastrado." }, 409);
      leads.push({
        ...data,
        id: leads.length + 1,
        telefone: normalized,
        versao: 1,
        criado_em: "2026-12-29 12:00:00",
        atualizado_em: "2026-12-29 12:00:00",
      });
      return json({ lead_id: leads.length, message: "Lead cadastrado." }, 201);
    }
    const id = Number(path.split("/").at(-1)),
      lead = leads.find((l) => l.id === id);
    if (!lead) return json({ message: "Lead não encontrado." }, 404);
    if (isPost) {
      const data = req.postDataJSON();
      if (data.versao !== lead.versao)
        return json({ message: "Lead alterado por outro atendente." }, 409);
      const phone = data.telefone.replace(/\D/g, "");
      Object.assign(lead, {
        ...data,
        telefone: phone.length === 11 ? "55" + phone : phone,
        versao: lead.versao + 1,
      });
      return json({ lead_id: id, message: "Lead atualizado." });
    }
    return json({
      lead,
      eventos: [
        {
          id: 1,
          acao: "criado",
          etapa_nova: "novo",
          criado_em: "2026-12-29 12:00:00",
        },
      ],
    });
  });
  await page.goto(base);
  await page.getByLabel("Usuário", { exact: true }).fill("admin-teste");
  await page.getByLabel("Senha", { exact: true }).fill("teste-local");
  await page.getByRole("button", { name: "Entrar", exact: true }).click();
  await page.getByRole("heading", { name: "Visão geral" }).waitFor();
  await page
    .getByRole("button", { name: "Novo lead", exact: true })
    .first()
    .click();
  await page
    .getByRole("dialog")
    .getByLabel("Nome", { exact: true })
    .fill("Ana Teste");
  await page
    .getByRole("dialog")
    .getByLabel("Telefone", { exact: true })
    .fill("(98) 99999-1234");
  await page
    .getByRole("dialog")
    .getByLabel("Origem", { exact: true })
    .fill("Facebook");
  await page.getByRole("button", { name: "Salvar", exact: true }).click();
  await page.getByText("Lead cadastrado.", { exact: true }).waitFor();
  await page.getByRole("button", { name: /Ana Teste/ }).waitFor();
  await page
    .getByRole("button", { name: "Leads", exact: true })
    .first()
    .click();
  await page.getByRole("button", { name: /Ana Teste/ }).waitFor();
  await page.getByRole("textbox", { name: "Pesquisar leads" }).fill("ZZ");
  await page.getByText("Nenhum lead encontrado", { exact: true }).waitFor();
  await page.getByRole("textbox", { name: "Pesquisar leads" }).fill("Ana");
  await page.getByRole("button", { name: /Ana Teste/ }).click();
  await page.getByRole("combobox",{name:"Etapa",exact:true}).click();
  await page.getByRole("option",{name:"Agendado",exact:true}).click();
  await page.getByRole("button", { name: "Salvar", exact: true }).click();
  await page.getByText("Lead atualizado.", { exact: true }).waitFor();
  await page
    .getByRole("button", { name: "Funil", exact: true })
    .first()
    .click();
  await page
    .locator(".column")
    .filter({
      has: page.getByRole("heading", { name: "Agendado", exact: true }),
    })
    .getByRole("button", { name: /Ana Teste/ })
    .waitFor();
  await page
    .getByRole("button", { name: "Novo lead", exact: true })
    .first()
    .click();
  await page
    .getByRole("dialog")
    .getByLabel("Nome", { exact: true })
    .fill("Duplicado");
  await page
    .getByRole("dialog")
    .getByLabel("Telefone", { exact: true })
    .fill("(98) 99999-1234");
  await page.getByRole("button", { name: "Salvar", exact: true }).click();
  await page.getByText("Telefone já cadastrado.", { exact: true }).waitFor();
  await page.getByRole("button", { name: "Cancelar", exact: true }).click();
  assert.equal(leads.length, 1);
  await page.getByRole("button", { name: "Visão geral", exact: true }).click();
  await page.getByRole("button", { name: /Ana Teste/ }).waitFor();
  assert.equal(
    await page.evaluate(
      () => document.documentElement.scrollWidth <= innerWidth,
    ),
    true,
  );
  if (process.env.CRM_SCREENSHOTS)
    await page.screenshot({
      path: process.env.CRM_SCREENSHOTS + "/desktop.png",
      fullPage: true,
    });
  await page.getByRole("button",{name:"Conexão WhatsApp",exact:true}).click();
  await page.getByLabel("ID do canal",{exact:true}).fill("channel-test");
  await page.getByLabel("Chave secreta (API Key)",{exact:true}).fill("sk_live_mock_test_only");
  assert.equal(await page.getByLabel("Client-Token",{exact:true}).count(),0);
  await page.getByLabel("Domínio HTTPS do backend",{exact:true}).fill("https://example.com");
  await page.getByRole("button",{name:"Salvar configuração"}).click();
  await page.getByText("Configuração salva.",{exact:true}).waitFor();
  assert.equal(await page.getByLabel("Chave secreta (API Key)",{exact:true}).inputValue(),"");
  if(process.env.CRM_SCREENSHOTS)await page.screenshot({path:process.env.CRM_SCREENSHOTS+"/omni-config.png",fullPage:true});
  await page.getByRole("button",{name:"Gerar QR Code"}).click();
  await page.getByRole("img",{name:"QR Code para conectar o WhatsApp"}).waitFor();
  await page.getByRole("button",{name:"Verificar conexão"}).click();
  await page.getByText("Conectado",{exact:true}).waitFor();
  await page.getByRole("button",{name:"Registrar webhooks"}).click();
  await page.getByText("Webhooks registrados.",{exact:true}).waitFor();
  await page.getByRole("navigation",{name:"Menu principal"}).getByRole("button",{name:"Conversas",exact:true}).click();
  await page.getByRole("button",{name:/Cliente Teste/}).click();
  await page.getByText("Quero conhecer o clube",{exact:true}).last().waitFor();
  await page.getByRole("button",{name:"Assumir",exact:true}).click();
  await page.getByRole("textbox",{name:"Mensagem",exact:true}).fill("Olá! Vamos agendar sua visita?");
  await page.getByRole("button",{name:"Enviar mensagem"}).click();
  await page.locator(".bubble").getByText("Olá! Vamos agendar sua visita?",{exact:true}).waitFor();
  assert.equal(messages.length,2);
  await page.getByRole("button",{name:"Ver lead",exact:true}).click();
  await page.getByRole("dialog").getByLabel("Nome",{exact:true}).waitFor();
  await page.getByRole("button",{name:"Cancelar",exact:true}).click();
  if(process.env.CRM_SCREENSHOTS)await page.screenshot({path:process.env.CRM_SCREENSHOTS+"/inbox.png",fullPage:true});
  await page.setViewportSize({ width: 390, height: 844 });
  await page.getByRole("button",{name:"Voltar às conversas"}).click();
  await page
    .getByRole("navigation", { name: "Navegação móvel" })
    .getByRole("button", { name: "Leads", exact: true })
    .click();
  await page.getByRole("button", { name: /Ana Teste/ }).waitFor();
  assert.equal(
    await page.evaluate(
      () => document.documentElement.scrollWidth <= innerWidth,
    ),
    true,
  );
  await page.getByRole("button", { name: /Ana Teste/ }).click();
  await page.getByRole("dialog").getByLabel("Nome", { exact: true }).waitFor();
  assert.equal(
    await page.evaluate(
      () =>
        document.querySelector("dialog").getBoundingClientRect().width <=
        innerWidth,
    ),
    true,
  );
  const combo=page.getByRole("combobox",{name:"Etapa",exact:true});
  await combo.focus();
  await combo.press("ArrowDown");
  await combo.press("Home");
  await combo.press("Enter");
  assert.match(await combo.innerText(),/Novo contato/);
  assert.equal(await page.locator("select").count(),0);
  await page.getByRole("button", { name: "Cancelar", exact: true }).click();
  await page
    .getByRole("navigation", { name: "Navegação móvel" })
    .getByRole("button", { name: "Funil", exact: true })
    .click();
  await page.getByRole("button", { name: /Ana Teste/ }).waitFor();
  assert.equal(
    await page.evaluate(
      () => document.documentElement.scrollWidth <= innerWidth,
    ),
    true,
  );
  await page
    .getByRole("navigation", { name: "Navegação móvel" })
    .getByRole("button", { name: "Início", exact: true })
    .click();
  await page.getByRole("button", { name: /Ana Teste/ }).waitFor();
  if (process.env.CRM_SCREENSHOTS)
    await page.screenshot({
      path: process.env.CRM_SCREENSHOTS + "/mobile.png",
      fullPage: true,
    });
  await page.getByRole("navigation",{name:"Navegação móvel"}).getByRole("button",{name:"Conversas",exact:true}).click();
  await page.getByRole("button",{name:/Cliente Teste/}).click();
  await page.locator(".bubble").getByText("Olá! Vamos agendar sua visita?",{exact:true}).waitFor();
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
  assert.equal(await page.locator(".composer").evaluate(el=>{const r=el.getBoundingClientRect();return r.bottom<=innerHeight&&r.top>=0&&document.elementFromPoint(r.left+15,r.top+15)?.closest(".composer")===el}),true);
  if(process.env.CRM_SCREENSHOTS)await page.screenshot({path:process.env.CRM_SCREENSHOTS+"/inbox-mobile.png",fullPage:true});
  await page.getByRole("button",{name:"Voltar às conversas"}).click();
  await page.getByRole("button",{name:/Cliente Teste/}).waitFor();
  await page.getByRole("button", { name: "Conta", exact: true }).click();
  await page
    .getByRole("button", { name: "Sair", exact: true })
    .filter({ visible: true })
    .click();
  await page.getByRole("heading", { name: "Entrar no CRM" }).waitFor();
  assert.deepEqual(errors, []);
  console.log(
    "OK: login/CSRF, cadastro, busca, edição, funil, duplicidade, select customizado, conexão/QR, conversas, mensagens, mobile/desktop e logout (API simulada).",
  );
} catch(error) {
  if(process.env.CRM_SCREENSHOTS&&browser)await browser.contexts()[0]?.pages()[0]?.screenshot({path:process.env.CRM_SCREENSHOTS+"/failure.png",fullPage:true}).catch(()=>{});
  throw error;
} finally {
  await browser?.close();
  server.kill();
}
