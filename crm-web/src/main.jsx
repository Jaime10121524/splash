import React, { useState, useEffect, useCallback, useRef } from "react";
import { createRoot } from "react-dom/client";
import {
  Waves,
  LayoutDashboard,
  UsersRound,
  Columns3,
  MessageCircle,
  Plus,
  Search,
  ChevronLeft,
  ChevronRight,
  RefreshCw,
  ArrowUpRight,
  CalendarDays,
  ShoppingBag,
  X,
  LogOut,
  UserRound,
  Phone,
  Clock3,
  AlertCircle,
  Check,
  Menu,
  ChevronDown,
  LockKeyhole,
} from "lucide-react";
import { api } from "./api.js";
import {
  STAGES,
  stageOf,
  canAccess,
  initials,
  phoneLabel,
  phoneInput,
  normalizePhone,
  summary,
  formatDate,
} from "./domain.js";
import "./styles.css";
import SelectField from "./SelectField.jsx";
import Inbox, {Connection} from "./Inbox.jsx";

const routes = [
  { id: "inicio", name: "Visão geral", icon: LayoutDashboard },
  { id: "conversas", name: "Conversas", icon: MessageCircle },
  { id: "leads", name: "Leads", icon: UsersRound },
  { id: "funil", name: "Funil", icon: Columns3 },
];
const emptyList = { leads: [], counts: {}, total: 0, page: 1, limit: 30 };
const newLead = {
  nome: "",
  telefone: "",
  origem: "",
  observacoes: "",
  etapa: "novo",
};
function Brand() {
  return (
    <div className="brand">
      <div className="brand-mark">
        <Waves size={24} />
      </div>
      <div>
        <strong>
          Splash<span>CRM</span>
        </strong>
      </div>
    </div>
  );
}
function Notice({ children, kind = "error" }) {
  return (
    <div
      className={"notice " + kind}
      role={kind === "error" ? "alert" : "status"}
    >
      {kind === "error" ? <AlertCircle size={19} /> : <Check size={19} />}
      <span>{children}</span>
    </div>
  );
}
function Stage({ id }) {
  const s = stageOf(id);
  return (
    <span className="stage" style={{ "--color": s.color }}>
      <i />
      {s.label}
    </span>
  );
}
function Avatar({ name }) {
  return (
    <div className="avatar" aria-hidden="true">
      {initials(name)}
    </div>
  );
}
function Spinner() {
  return (
    <div className="loading" role="status">
      <span className="spinner" />
      Carregando…
    </div>
  );
}
function Empty({
  title = "Nenhum lead por aqui",
  desc = "Adicione um contato para começar.",
  onAdd,
}) {
  return (
    <div className="empty">
      <div className="empty-icon">
        <UsersRound size={28} />
      </div>
      <h3>{title}</h3>
      <p>{desc}</p>
      {onAdd && (
        <button className="primary" onClick={onAdd}>
          <Plus size={18} />
          Novo lead
        </button>
      )}
    </div>
  );
}
function Login({ onLogin, initialError }) {
  const [user, setUser] = useState(""),
    [pass, setPass] = useState(""),
    [err, setErr] = useState(initialError ?? ""),
    [busy, setBusy] = useState(false);
  async function submit(e) {
    e.preventDefault();
    if (busy) return;
    setBusy(true);
    setErr("");
    try {
      const session = await api.login(user.trim(), pass);
      onLogin(session);
    } catch (error) {
      setErr(error.message);
    } finally {
      setBusy(false);
    }
  }
  return (
    <main className="login-page">
      <div className="login-art">
        <Brand />
        <div>
          <div className="login-symbol">
            <MessageCircle size={70} />
          </div>
          <h1>O relacionamento começa aqui.</h1>
          <p>Organize contatos e acompanhe cada oportunidade do Splash.</p>
        </div>
      </div>
      <section className="login-panel">
        <div className="login-form">
          <Brand />
          <h1>Entrar no CRM</h1>
          <p>Use sua conta do Splash.</p>
          {err && <Notice>{err}</Notice>}
          <form onSubmit={submit}>
            <label>
              Usuário
              <input
                autoComplete="username"
                required
                value={user}
                onChange={(e) => setUser(e.target.value)}
                autoFocus
              />
            </label>
            <label>
              Senha
              <input
                type="password"
                autoComplete="current-password"
                required
                value={pass}
                onChange={(e) => setPass(e.target.value)}
              />
            </label>
            <button className="primary full" disabled={busy}>
              {busy ? "Entrando…" : "Entrar"}
            </button>
          </form>
          <a className="back-link" href="/">
            Voltar ao Splash Gestão <ArrowUpRight size={15} />
          </a>
        </div>
      </section>
    </main>
  );
}
function LeadRow({ lead, onOpen }) {
  return (
    <button className="lead-row" onClick={() => onOpen(lead.id)}>
      <Avatar name={lead.nome} />
      <div className="contact-info">
        <strong>{lead.nome}</strong>
        <span>{phoneLabel(lead.telefone)}</span>
      </div>
      <Stage id={lead.etapa} />
      <ChevronRight className="row-arrow" size={18} />
    </button>
  );
}
function Pager({ page, total, limit, onChange }) {
  const pages = Math.max(1, Math.ceil(total / limit));
  return (
    <div className="pager">
      <span>
        {total} lead{total === 1 ? "" : "s"} · Página {page} de {pages}
      </span>
      <div>
        <button
          className="icon-button"
          aria-label="Página anterior"
          disabled={page <= 1}
          onClick={() => onChange(page - 1)}
        >
          <ChevronLeft size={18} />
        </button>
        <button
          className="icon-button"
          aria-label="Próxima página"
          disabled={page >= pages}
          onClick={() => onChange(page + 1)}
        >
          <ChevronRight size={18} />
        </button>
      </div>
    </div>
  );
}
function LeadDialog({ id, onClose, onSaved, onAuthError }) {
  const [form, setForm] = useState(newLead),
    [events, setEvents] = useState([]),
    [loading, setLoading] = useState(Boolean(id)),
    [busy, setBusy] = useState(false),
    [err, setErr] = useState("");
  const dialog = useRef(null);
  useEffect(() => {
    const el = dialog.current;
    el?.showModal();
    return () => el?.close();
  }, []);
  const reload = useCallback(async () => {
    if (!id) return;
    setLoading(true);
    setErr("");
    try {
      const data = await api.detail(id);
      setForm({
        ...data.lead,
        telefone: phoneInput(data.lead.telefone),
        origem: data.lead.origem ?? "",
        observacoes: data.lead.observacoes ?? "",
      });
      setEvents(data.eventos ?? []);
    } catch (e) {
      if (e.status === 401) onAuthError();
      else setErr(e.message);
    } finally {
      setLoading(false);
    }
  }, [id, onAuthError]);
  useEffect(() => {
    reload();
  }, [reload]);
  const set = (key, value) => setForm((old) => ({ ...old, [key]: value }));
  async function submit(e) {
    e.preventDefault();
    if (busy || loading) return;
    setErr("");
    if (!normalizePhone(form.telefone)) {
      setErr("Informe um telefone válido com DDD.");
      return;
    }
    setBusy(true);
    try {
      const payload = {
        nome: form.nome.trim(),
        telefone: form.telefone,
        origem: form.origem,
        observacoes: form.observacoes,
        etapa: form.etapa,
        versao: form.versao,
      };
      await (id ? api.update(id, payload) : api.create(payload));
      onSaved(id ? "Lead atualizado." : "Lead cadastrado.");
    } catch (e) {
      if (e.status === 401) onAuthError();
      else setErr(e.message);
    } finally {
      setBusy(false);
    }
  }
  return (
    <dialog
      ref={dialog}
      className="lead-dialog"
      onCancel={(e) => {
        e.preventDefault();
        if (!busy) onClose();
      }}
    >
      <header>
        <div>
          <h2>{id ? "Detalhes do lead" : "Novo lead"}</h2>
          <p>{id ? "Dados, etapa e histórico" : "Registre um novo contato."}</p>
        </div>
        <button
          className="icon-button"
          aria-label="Fechar"
          disabled={busy}
          onClick={onClose}
        >
          <X size={22} />
        </button>
      </header>
      {loading ? (
        <Spinner />
      ) : (
        <form onSubmit={submit} className="dialog-form">
          <div className="dialog-content">
            {err && <Notice>{err}</Notice>}
            {id && !form.versao ? (
              <button type="button" className="secondary" onClick={reload}>
                <RefreshCw size={16} />
                Tentar novamente
              </button>
            ) : (
              <>
                <label>
                  Nome
                  <input
                    required
                    maxLength={150}
                    value={form.nome}
                    onChange={(e) => set("nome", e.target.value)}
                    autoFocus
                  />
                </label>
                <label>
                  Telefone
                  <input
                    required
                    type="tel"
                    maxLength={40}
                    placeholder="(98) 99999-9999"
                    value={form.telefone}
                    onChange={(e) => set("telefone", e.target.value)}
                  />
                </label>
                <label>
                  Etapa
<SelectField label="Etapa" value={form.etapa} onChange={v=>set("etapa",v)} options={STAGES.map(x=>({value:x.id,label:x.label}))}/>
                </label>
                <label>
                  Origem
                  <input
                    maxLength={100}
                    value={form.origem}
                    placeholder="Ex.: Facebook, indicação…"
                    onChange={(e) => set("origem", e.target.value)}
                  />
                </label>
                <label>
                  Observações
                  <textarea
                    rows={3}
                    maxLength={3000}
                    value={form.observacoes}
                    onChange={(e) => set("observacoes", e.target.value)}
                  />
                </label>
                {id && (
                  <section className="history">
                    <h3>
                      <Clock3 size={17} />
                      Histórico
                    </h3>
                    {events.length ? (
                      events.map((e) => (
                        <div className="history-item" key={e.id}>
                          <i />
                          <div>
                            <strong>
                              {e.acao === "criado"
                                ? "Lead criado"
                                : e.acao === "etapa"
                                  ? "Etapa alterada"
                                  : "Dados atualizados"}
                            </strong>
                            <span>
                              {e.etapa_anterior &&
                              e.etapa_anterior !== e.etapa_nova
                                ? stageOf(e.etapa_anterior).label + " → "
                                : ""}
                              {stageOf(e.etapa_nova).label} ·{" "}
                              {formatDate(e.criado_em)}
                            </span>
                          </div>
                        </div>
                      ))
                    ) : (
                      <p>Nenhum evento.</p>
                    )}
                  </section>
                )}
              </>
            )}
          </div>
          <footer>
            {id && err && form.versao && (
              <button
                type="button"
                className="secondary"
                onClick={reload}
                disabled={busy}
              >
                Recarregar
              </button>
            )}
            <button
              type="button"
              className="secondary"
              disabled={busy}
              onClick={onClose}
            >
              Cancelar
            </button>
            <button
              className="primary"
              disabled={busy || Boolean(id && !form.versao)}
            >
              {busy ? "Salvando…" : "Salvar"}
            </button>
          </footer>
        </form>
      )}
    </dialog>
  );
}
function Dashboard({ data, onOpen, onAdd, onFilter, onInbox }) {
  const stats = summary(data.counts);
  const cards = [
    {
      name: "Total de leads",
      value: stats.total,
      icon: UsersRound,
      key: "",
      color: "blue",
    },
    {
      name: "Em atendimento",
      value: Number(data.counts?.atendimento ?? 0),
      icon: MessageCircle,
      key: "atendimento",
      color: "violet",
    },
    {
      name: "Agendados",
      value: stats.agendados,
      icon: CalendarDays,
      key: "agendado",
      color: "amber",
    },
    {
      name: "Vendas no funil",
      value: stats.vendas,
      icon: ShoppingBag,
      key: "venda",
      color: "green",
    },
  ];
  return (
    <>
      <div className="welcome">
        <div>
          <h1>Visão geral</h1>
          <p>Acompanhe seus contatos e oportunidades em um só lugar.</p>
        </div>
        <button className="primary" onClick={onAdd}>
          <Plus size={19} />
          Novo lead
        </button>
      </div>
      <div className="stats-grid">
        {cards.map(({ name, value, icon: Icon, key, color }) => (
          <button
            className="stat-card"
            key={name}
            onClick={() => onFilter(key)}
          >
            <span className={"stat-icon " + color}>
              <Icon size={21} />
            </span>
            <span>{name}</span>
            <strong>{value}</strong>
            <ArrowUpRight className="stat-arrow" size={17} />
          </button>
        ))}
      </div>
      <div className="dashboard-grid">
        <section className="panel">
          <div className="panel-head">
            <h2>Funil comercial</h2>
            <button className="text-button" onClick={() => onFilter("")}>
              Ver leads <ChevronRight size={15} />
            </button>
          </div>
          <div className="stage-bars">
            {STAGES.map((s) => (
              <button
                key={s.id}
                className="stage-bar"
                onClick={() => onFilter(s.id)}
              >
                <span>{s.label}</span>
                <div className="bar-track">
                  <div
                    style={{
                      width:
                        (stats.total
                          ? (100 * Number(data.counts?.[s.id] ?? 0)) /
                            stats.total
                          : 0) + "%",
                      background: s.color,
                    }}
                  />
                </div>
                <b>{data.counts?.[s.id] ?? 0}</b>
              </button>
            ))}
          </div>
        </section>
        <section className="panel">
          <div className="panel-head">
            <h2>Contatos recentes</h2>
            <button className="text-button" onClick={() => onFilter("")}>
              Ver todos <ChevronRight size={15} />
            </button>
          </div>
          {data.leads.length ? (
            data.leads
              .slice(0, 5)
              .map((lead) => (
                <LeadRow key={lead.id} lead={lead} onOpen={onOpen} />
              ))
          ) : (
            <Empty onAdd={onAdd} />
          )}
        </section>
      </div>
<section className="channel-card"><div className="channel-icon"><MessageCircle size={23}/></div><div><strong>WhatsApp</strong><p>Acompanhe as conversas e a conexão do atendimento.</p></div><button className="secondary" onClick={onInbox}>Abrir conversas <ChevronRight size={17}/></button></section>
    </>
  );
}
function Leads({
  data,
  query,
  setQuery,
  stage,
  setStage,
  page,
  setPage,
  onOpen,
  onAdd,
}) {
  return (
    <>
      <div className="page-heading">
        <div>
          <h1>Leads</h1>
          <p>Gerencie seus contatos e o progresso das negociações.</p>
        </div>
        <button className="primary" onClick={onAdd}>
          <Plus size={19} />
          Novo lead
        </button>
      </div>
      <section className="panel lead-panel">
        <div className="filters">
          <label className="search-field">
            <Search size={18} />
            <input
              aria-label="Pesquisar leads"
              placeholder="Nome ou telefone"
              value={query}
              onChange={(e) => {
                setQuery(e.target.value);
                setPage(1);
              }}
            />
          </label>
<SelectField label="Filtrar por etapa" value={stage} onChange={v=>{setStage(v);setPage(1)}} options={[{value:"",label:"Todas as etapas"},...STAGES.map(x=>({value:x.id,label:x.label}))]}/>
        </div>
        {data.leads.length ? (
          data.leads.map((lead) => (
            <LeadRow key={lead.id} lead={lead} onOpen={onOpen} />
          ))
        ) : (
          <Empty
            title={
              query || stage ? "Nenhum lead encontrado" : "Nenhum lead por aqui"
            }
            desc={
              query || stage
                ? "Tente outro filtro."
                : "Adicione um contato para começar."
            }
            onAdd={!query && !stage ? onAdd : undefined}
          />
        )}
        <Pager
          page={page}
          total={data.total}
          limit={data.limit}
          onChange={setPage}
        />
      </section>
    </>
  );
}
function Board({ data, onOpen, onAdd, onFilter }) {
  return (
    <>
      <div className="page-heading">
        <div>
          <h1>Funil comercial</h1>
          <p>Selecione um cartão para atualizar a etapa.</p>
        </div>
        <button className="primary" onClick={onAdd}>
          <Plus size={19} />
          Novo lead
        </button>
      </div>
      <div
        className="board"
        tabIndex={0}
        aria-label="Funil, role horizontalmente"
      >
        {STAGES.map((s) => {
          const leads = data.leads.filter((l) => l.etapa === s.id);
          return (
            <section
              key={s.id}
              className="column"
              style={{ "--color": s.color }}
            >
              <div className="column-head">
                <i />
                <h2>{s.label}</h2>
                <span>{data.counts?.[s.id] ?? 0}</span>
              </div>
              {leads.length ? (
                leads.map((lead) => (
                  <button
                    className="board-card"
                    key={lead.id}
                    onClick={() => onOpen(lead.id)}
                  >
                    <div>
                      <Avatar name={lead.nome} />
                      <strong>{lead.nome}</strong>
                    </div>
                    <span>
                      <Phone size={14} />
                      {phoneLabel(lead.telefone)}
                    </span>
                    {lead.origem && <small>{lead.origem}</small>}
                  </button>
                ))
              ) : (
                <div className="board-empty">Nenhum contato exibido</div>
              )}
              {Number(data.counts?.[s.id] ?? 0) > leads.length && (
                <button
                  className="text-button board-more"
                  onClick={() => onFilter(s.id)}
                >
                  Ver todos desta etapa <ChevronRight size={16} />
                </button>
              )}
            </section>
          );
        })}
      </div>
      <p className="muted small">
        O quadro mostra até 100 contatos recentes. As etapas são operacionais do
        CRM; não criam vendas ou agendamentos no Splash nesta fase.
      </p>
    </>
  );
}
function App() {
  const [session, setSession] = useState(null),
    [sessionError, setSessionError] = useState(""),
    [checking, setChecking] = useState(true),
    [view, setView] = useState("inicio"),
    [data, setData] = useState(emptyList),
    [loading, setLoading] = useState(false),
    [error, setError] = useState(""),
    [toast, setToast] = useState(""),
    [query, setQuery] = useState(""),
    [stage, setStage] = useState(""),
    [page, setPage] = useState(1),
    [revision, setRevision] = useState(0),
    [modal, setModal] = useState(null),
    [menu, setMenu] = useState(false),
    [logoutBusy, setLogoutBusy] = useState(false);
  const authError = useCallback(() => {
    setSession(null);
    setData(emptyList);
    setModal(null);
    setSessionError("Sua sessão expirou. Entre novamente.");
  }, []);
  useEffect(() => {
    let active = true;
    api
      .session()
      .then((s) => {
        if (active) setSession(s);
      })
      .catch((e) => {
        if (active) setSessionError(e.message);
      })
      .finally(() => {
        if (active) setChecking(false);
      });
    return () => {
      active = false;
    };
  }, []);
  const authorized = Boolean(session?.authenticated && canAccess(session.user));
  useEffect(() => {
    if (!authorized || view==="conversas" || view==="conexao") {setLoading(false);return;}
    const controller = new AbortController();
    const timer = setTimeout(
      async () => {
        setLoading(true);
        setError("");
        try {
          const result = await api.list({
            q: view === "leads" ? query : "",
            etapa: view === "leads" ? stage : "",
            page: view === "leads" ? page : 1,
            limit: view === "funil" ? 100 : view === "inicio" ? 5 : 30,
            signal: controller.signal,
          });
          if (!controller.signal.aborted) setData(result);
        } catch (e) {
          if (controller.signal.aborted) return;
          if (e.status === 401) authError();
          else {
            setError(e.message);
            setData(emptyList);
          }
        } finally {
          if (!controller.signal.aborted) setLoading(false);
        }
      },
      view === "leads" && query ? 250 : 0,
    );
    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [authorized, view, query, stage, page, revision, authError]);
  useEffect(() => {
    if (!toast) return;
    const t = setTimeout(() => setToast(""), 3500);
    return () => clearTimeout(t);
  }, [toast]);
  const navigate = (id) => {
    setToast("");
    setView(id);
    setQuery("");
    setStage("");
    setPage(1);
    setData(emptyList);
    setError("");
    setMenu(false);
    setRevision((r) => r + 1);
  };
  const filter = (id) => {
    setView("leads");
    setQuery("");
    setStage(id);
    setPage(1);
    setData(emptyList);
    setRevision((r) => r + 1);
  };
  const open = (id) => setModal({ id });
  const add = () => open(null);
  async function logout() {
    if (logoutBusy) return;
    setLogoutBusy(true);
    try {
      await api.logout();
      setSession(null);
      setData(emptyList);
      setModal(null);
      setSessionError("");
      navigate("inicio");
    } catch (e) {
      if (e.status === 401) authError();
      else setError(e.message);
    } finally {
      setLogoutBusy(false);
    }
  }
  if (checking)
    return (
      <div className="boot">
        <Brand />
        <Spinner />
      </div>
    );
  if (!session?.authenticated)
    return (
      <Login
        initialError={sessionError}
        onLogin={(s) => {
          setSession(s);
          setSessionError("");
          navigate("inicio");
        }}
      />
    );
  if (!authorized)
    return (
      <main className="boot">
        <Brand />
        <LockKeyhole size={38} />
        <h1>Acesso restrito</h1>
        <p>Seu perfil não possui acesso ao CRM.</p>
        {error && <Notice>{error}</Notice>}
        <button className="primary" onClick={logout} disabled={logoutBusy}>
          Sair
        </button>
      </main>
    );
  return (
    <div className="app-shell">
      <aside className="sidebar">
        <Brand />
        <div className="workspace-label">ATENDIMENTO COMERCIAL</div>
        <nav aria-label="Menu principal">
          {routes.map(({ id, name, icon: Icon }) => (
            <button
              key={id}
              className={view === id ? "active" : ""}
              onClick={() => navigate(id)}
              aria-current={view === id ? "page" : undefined}
            >
              <Icon size={20} />
              {name}
            </button>
          ))}
          {session.user.groups.includes("admin")&&<button className={view==="conexao"?"active":""} onClick={()=>navigate("conexao")}><MessageCircle size={20}/>Conexão WhatsApp</button>}
        </nav>
        <div className="sidebar-bottom">
          <a href="/">
            <ArrowUpRight size={18} />
            Splash Gestão
          </a>
          <div className="profile">
            <Avatar name={session.user.username} />
            <div>
              <strong>{session.user.username}</strong>
              <span>{session.user.role}</span>
            </div>
            <button
              className="icon-button"
              onClick={logout}
              disabled={logoutBusy}
              aria-label="Sair"
            >
              <LogOut size={18} />
            </button>
          </div>
        </div>
      </aside>
      <div className="workspace">
        <header className="topbar">
          <div className="mobile-brand">
            <Brand />
          </div>
          <div className="desktop-crumb">
            Comercial <ChevronRight size={15} />{" "}
            <strong>{routes.find((r) => r.id === view)?.name??"Conexão WhatsApp"}</strong>
          </div>
          <div className="topbar-right">
            <button
              className="icon-button"
              aria-label="Atualizar"
              onClick={() => setRevision((r) => r + 1)}
              disabled={loading}
            >
              <RefreshCw size={19} />
            </button>
            <a className="desktop-account" href="/" title="Splash Gestão">
              <UserRound size={18} />
            </a>
            <button
              className="icon-button mobile-account"
              aria-label="Conta"
              aria-expanded={menu}
              onClick={() => setMenu((v) => !v)}
            >
              <Avatar name={session.user.username} />
            </button>
          </div>
        </header>
        {menu && (
          <div className="account-menu">
            <strong>{session.user.username}</strong>
            <a href="/">
              Splash Gestão <ArrowUpRight size={16} />
            </a>
            <button onClick={logout} disabled={logoutBusy}>
              <LogOut size={16} />
              Sair
            </button>
          </div>
        )}
        <main className="main">
          {error && <Notice>{error}</Notice>}
          {toast && <Notice kind="success">{toast}</Notice>}
          {loading && (
            <div
              className="refresh-indicator"
              aria-label="Carregando"
              role="status"
            />
          )}
          {view === "inicio" ? (
            <Dashboard
              data={data}
              onOpen={open}
              onAdd={add}
              onFilter={filter}
              onInbox={()=>navigate("conversas")}
            />
          ) : view === "conversas" ? (<Inbox user={session.user} onOpenLead={open} onConnect={()=>navigate("conexao")} onAuthError={authError}/>) : view === "conexao" ? (<Connection onAuthError={authError}/>) : view === "leads" ? (
            <Leads
              data={data}
              query={query}
              setQuery={setQuery}
              stage={stage}
              setStage={setStage}
              page={page}
              setPage={setPage}
              onOpen={open}
              onAdd={add}
            />
          ) : (
            <Board data={data} onOpen={open} onAdd={add} onFilter={filter} />
          )}
        </main>
        <nav className="bottom-nav" aria-label="Navegação móvel">
          {routes.map(({ id, name, icon: Icon }) => (
            <button
              key={id}
              className={view === id ? "active" : ""}
              onClick={() => navigate(id)}
              aria-current={view === id ? "page" : undefined}
            >
              <Icon size={22} />
              <span>{id === "inicio" ? "Início" : name}</span>
            </button>
          ))}
          <button onClick={add}>
            <Plus size={23} />
            <span>Novo</span>
          </button>
        </nav>
      </div>
      {modal && (
        <LeadDialog
          id={modal.id}
          onClose={() => setModal(null)}
          onSaved={(msg) => {
            setModal(null);
            setToast(msg);
            setRevision((r) => r + 1);
          }}
          onAuthError={authError}
        />
      )}
    </div>
  );
}
createRoot(document.getElementById("root")).render(<App />);
