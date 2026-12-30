import React,{useState,useEffect,useRef,useCallback} from "react";
import { MessageCircle, Search, Plus, Send, ArrowLeft, RefreshCw, Check, CheckCheck, AlertCircle, QrCode, Settings, UserRound, ChevronLeft, ChevronRight, Headset, X } from "lucide-react";
import {api} from "./api.js";
import {initials,phoneLabel,formatDate} from "./domain.js";

function ErrorBox({message}){return message?<div className="notice error" role="alert"><AlertCircle size={17}/>{message}</div>:null}
function Identity({name}){return <div className="avatar">{initials(name)}</div>}
function statusIcon(s){return s==="lido"?<CheckCheck size={15} className="read-tick"/>:s==="entregue"?<CheckCheck size={15}/>:s==="enviado"?<Check size={15}/>:(s==="incerto"||s==="falhou")?<AlertCircle size={15}/>:null}
function statusText(s){return {enviado:"Enviada",entregue:"Entregue",lido:"Lida",pendente:"Aguardando confirmação",incerto:"Envio sem confirmação",falhou:"Falha no envio"}[s]||s}
export function Connection({onAuthError}){
  const [info,setInfo]=useState(null),[form,setForm]=useState({canal_id:"",secret_key:"",base_publica:""}),[busy,setBusy]=useState(false),[error,setError]=useState(""),[notice,setNotice]=useState(""),[qr,setQr]=useState("");
  const tries=useRef(0),actionLock=useRef(false);
  const [qrCycle,setQrCycle]=useState(0);
  const fail=e=>{if(e.status===401)onAuthError();else setError(e.message)};
  async function load(prefill=false){const d=await api.zapi();setInfo(d);if(prefill)setForm(f=>({...f,canal_id:d.canal_id??"",base_publica:d.base_publica??""}));return d}
  useEffect(()=>{load(true).catch(fail)},[]);
  async function act(op){
    if(actionLock.current)return;actionLock.current=true;setBusy(true);setError("");setNotice("");if(op==="qr")tries.current=1;
    try{
      if(op==="save"){const d=await api.saveZapi(form);setNotice(d.message);setQr("");setForm(f=>({...f,secret_key:""}));await load(true)}
      else{const d=await api.zapiAction(op);setNotice(d.message);if(op==="qr"){setQr(d.qr??"");setQrCycle(n=>n+1)}if(op==="status"&&d.conectado)setQr("");await load()}
    }catch(e){fail(e)}finally{actionLock.current=false;setBusy(false)}
  }
  useEffect(()=>{
    if(!qr)return;
    let live=true;
    const t=setTimeout(async()=>{
      if(actionLock.current){if(live)setQr("");return}
      actionLock.current=true;setBusy(true);
      try{
        const status=await api.zapiAction("status");
        if(!live)return;
        await load();
        if(status.conectado){setQr("");setNotice("WhatsApp conectado.");return}
        if(tries.current>=3){setQr("");setNotice("QR Code expirado. Gere um novo para conectar.");return}
        tries.current+=1;
        const next=await api.zapiAction("qr");
        if(live){if(next.conectado){await load();setNotice("WhatsApp conectado.")}setQr(next.qr??"");setQrCycle(n=>n+1)}
      }catch(e){if(live){setQr("");fail(e)}}finally{actionLock.current=false;setBusy(false)}
    },15000);
    return()=>{live=false;clearTimeout(t)};
  },[qr,qrCycle]);
  return <><div className="page-heading"><div><h1>Conexão WhatsApp</h1><p>Gerencie o canal WhatsApp Web da Z-API Omni.</p></div></div><ErrorBox message={error}/>{notice&&<div className="notice success" role="status"><Check size={18}/>{notice}</div>}
  <div className="connection-grid"><section className="panel config-panel"><h2><Settings size={18}/>Configuração</h2>{info&&!info.chave_pronta&&<div className="notice error">A chave CRM_ZAPI_ENCRYPTION_KEY ainda não foi configurada no backend. Nenhum token será salvo sem criptografia.</div>}
  <form onSubmit={e=>{e.preventDefault();act("save")}}>
    {info?.legado&&<div className="notice">A configuração antiga foi preservada. Informe as credenciais da Omni para ativar a nova conexão.</div>}
    <label>ID do canal<input disabled={!info||busy} value={form.canal_id} autoComplete="off" placeholder="Copie o id da conexão splash" required onChange={e=>setForm(f=>({...f,canal_id:e.target.value}))}/></label>
    <label>Chave secreta (API Key)<input disabled={!info||busy} type="password" autoComplete="new-password" placeholder={info?.configurado?"Deixe vazio para manter":"sk_live_..."} required={!info?.configurado||form.canal_id!==info?.canal_id} value={form.secret_key} onChange={e=>setForm(f=>({...f,secret_key:e.target.value}))}/></label>
    <p className="small">No painel Omni, abra API e credenciais → Chaves de API → Criar chave. Use a chave secreta somente aqui. A Public Key e o token do canal não são necessários.</p>
    <label>Domínio HTTPS do backend<input disabled={!info||busy} type="url" placeholder="https://splash.exemplo.com.br" value={form.base_publica} onChange={e=>setForm(f=>({...f,base_publica:e.target.value}))}/></label>
    <button className="primary" disabled={busy||!info?.chave_pronta}>Salvar configuração</button>
  </form></section><section className="panel config-panel"><h2><QrCode size={19}/>Dispositivo conectado</h2><span className={"connection-state "+(info?.conectado?"online":"")}><i/>{info?.conectado?"Conectado":info?.configurado?"Desconectado":"Não configurado"}</span>
  {qr&&<div className="qr-frame"><img src={qr} alt="QR Code para conectar o WhatsApp"/><p>O QR Code é renovado automaticamente por até três tentativas. Abra WhatsApp Business → Aparelhos conectados → Conectar um aparelho. Escaneie este código.</p></div>}
  <div className="connection-actions"><button className="primary" disabled={busy||!info?.configurado} onClick={()=>act("qr")}><QrCode size={18}/>Gerar QR Code</button><button className="secondary" disabled={busy||!info?.configurado} onClick={()=>act("status")}><RefreshCw size={16}/>Verificar conexão</button><button className="secondary" disabled={busy||!info?.configurado||!info?.base_publica} onClick={()=>act("webhooks")}><Settings size={16}/>Registrar webhooks</button></div>
  <p className="small">{info?.webhooks_configurados?"Webhooks registrados. Confirme a entrega de um contato autorizado.":"Webhooks ainda não registrados. O recebimento real exige um domínio HTTPS acessível à Omni."}</p>
  </section></div></>
}
export default function Inbox({user,onConnect,onAuthError,onOpenLead}){
  const [rows,setRows]=useState([]),[query,setQuery]=useState(""),[page,setPage]=useState(1),[total,setTotal]=useState(0),[selected,setSelected]=useState(null),[chat,setChat]=useState(null),[text,setText]=useState(""),[err,setErr]=useState(""),[busy,setBusy]=useState(false),[newOpen,setNewOpen]=useState(false),[draft,setDraft]=useState({nome:"",telefone:"",autorizado:false}),[channel,setChannel]=useState(null);
  const messageArea=useRef(null),active=useRef(null),sendLock=useRef(false),scrollAfter=useRef(false),readKey=useRef("");
  const fail=useCallback(e=>{if(e.status===401)onAuthError();else setErr(e.message)},[onAuthError]);
  const refreshList=useCallback(async()=>{const data=await api.conversations({q:query,page});setRows(data.conversas);setTotal(data.total)},[query,page]);
  useEffect(()=>{let live=true;const run=()=>api.conversations({q:query,page}).then(d=>{if(live){setRows(d.conversas);setTotal(d.total)}}).catch(e=>{if(live)fail(e)});const first=setTimeout(run,query?250:0);const t=setInterval(run,7000);return()=>{live=false;clearTimeout(first);clearInterval(t)}},[query,page,fail]);
  useEffect(()=>{let live=true;const run=()=>api.zapi().then(x=>{if(live)setChannel(x)}).catch(e=>{if(live)fail(e)});run();const t=setInterval(run,15000);return()=>{live=false;clearInterval(t)}},[fail]);
  function open(id){active.current=id;setSelected(id);setChat(null);setErr("");setText("");scrollAfter.current=true;readKey.current=""}
  const reload=useCallback(async(id)=>{const d=await api.messages(id);if(active.current!==id)return;setChat(prev=>{
    if(prev&&prev.conversa.id===d.conversa.id&&prev.mensagens.length>50){const start=d.mensagens[0]?.id;return {...d,mais:prev.mais,mensagens:[...prev.mensagens.filter(m=>Number(m.id)<Number(start)),...d.mensagens]}}
    return d;
  });},[]);
  useEffect(()=>{if(!selected)return;const id=selected;reload(id).catch(fail);const t=setInterval(()=>reload(id).catch(fail),5000);return()=>clearInterval(t)},[selected,reload,fail]);
  useEffect(()=>{if(!selected)return;const previous=document.body.style.overflow;const mq=window.matchMedia("(max-width:959px)");const update=()=>{document.body.style.overflow=mq.matches?"hidden":previous};update();mq.addEventListener("change",update);return()=>{mq.removeEventListener("change",update);document.body.style.overflow=previous}},[selected]);
  const last=chat?.mensagens.at(-1)?.id;
  useEffect(()=>{if(scrollAfter.current&&messageArea.current){messageArea.current.scrollTop=messageArea.current.scrollHeight;scrollAfter.current=false}
    if(chat?.pode_enviar&&Number(chat.conversa.nao_lidas)>0&&last&&readKey.current!==selected+":"+last&&!sendLock.current){
      readKey.current=selected+":"+last;api.readConversation(selected,last).then(refreshList).catch(()=>{readKey.current=""});
    }
  },[last,chat?.pode_enviar,chat?.conversa.nao_lidas,selected,refreshList]);
  async function act(fn){if(sendLock.current)return;sendLock.current=true;setBusy(true);setErr("");try{await fn()}catch(e){fail(e)}finally{sendLock.current=false;setBusy(false)}}
  function send(e){e.preventDefault();if(!text.trim()||!chat?.pode_enviar||chat?.canal_ativo===false||!channel?.conectado)return;const id=selected,body=text.trim(),req=crypto.randomUUID();
    act(async()=>{const d=await api.sendText(id,{texto:body,request_id:req});setText("");if(d.situacao==="incerto"||d.situacao==="falhou"){setErr(d.message);api.zapi().then(setChannel).catch(()=>{})}scrollAfter.current=true;await reload(id);await refreshList()})
  }
  function start(e){e.preventDefault();act(async()=>{const d=await api.startConversation(draft);setNewOpen(false);setDraft({nome:"",telefone:"",autorizado:false});open(d.conversa_id);await refreshList()})}
  function older(){const id=selected;act(async()=>{const d=await api.messages(id,chat.mensagens[0].id);if(active.current===id)setChat(c=>({...c,mais:d.mais,mensagens:[...d.mensagens,...c.mensagens]}))})}
  return <><div className="page-heading"><div><h1>Conversas</h1><p>Central de atendimento WhatsApp.</p></div><button className="primary" disabled={!channel?.configurado} onClick={()=>setNewOpen(v=>!v)}><Plus size={18}/>Nova conversa</button></div>
  {!selected&&<ErrorBox message={err}/>}
  <div className="inbox-connection"><span className={"connection-state "+(channel?.conectado?"online":"")}><i/>{channel?.conectado?"WhatsApp conectado":"WhatsApp desconectado"}</span>{user.groups.includes("admin")&&<button className="text-button" onClick={onConnect}><Settings size={16}/>Conexão</button>}</div>
  {newOpen&&<section className="panel new-chat"><div className="panel-head"><h2>Nova conversa</h2><button className="icon-button" aria-label="Fechar" onClick={()=>setNewOpen(false)}><X size={18}/></button></div><form onSubmit={start}><label>Nome<input required value={draft.nome} onChange={e=>setDraft(d=>({...d,nome:e.target.value}))}/></label><label>Telefone<input type="tel" required value={draft.telefone} onChange={e=>setDraft(d=>({...d,telefone:e.target.value}))}/></label><label className="consent"><input type="checkbox" checked={draft.autorizado} onChange={e=>setDraft(d=>({...d,autorizado:e.target.checked}))}/>O contato autorizou o atendimento por WhatsApp.</label><button className="primary" disabled={busy||!draft.autorizado}>Abrir conversa</button></form></section>}
  <div className={"inbox-layout "+(selected?"chat-open":"")}>
    <section className="inbox-list panel"><label className="search-field"><Search size={18}/><input aria-label="Pesquisar conversas" placeholder="Buscar nome ou telefone" value={query} onChange={e=>{setQuery(e.target.value);setPage(1)}}/></label>
    {rows.length?rows.map(c=><button className={"inbox-contact "+(c.id==selected?"chosen":"")} key={c.id} onClick={()=>open(c.id)}><Identity name={c.nome}/><div className="contact-info"><strong>{c.nome}</strong><span>{c.ultima_mensagem||phoneLabel(c.telefone)}</span></div>{Number(c.nao_lidas)>0&&<span className="unread">{c.nao_lidas}</span>}{!c.responsavel_usuario_id&&<Headset size={16} className="muted"/>}</button>):<div className="empty"><MessageCircle size={30}/><h3>Nenhuma conversa</h3><p>Novas mensagens recebidas aparecerão aqui.</p></div>}
    <div className="pager"><span>{total} conversas</span><div><button className="icon-button" aria-label="Página anterior" disabled={page<=1} onClick={()=>setPage(p=>p-1)}><ChevronLeft size={18}/></button><button className="icon-button" aria-label="Próxima página" disabled={page*30>=total} onClick={()=>setPage(p=>p+1)}><ChevronRight size={18}/></button></div></div></section>
    <section className="chat-panel panel">{!selected?<div className="empty"><MessageCircle size={38}/><h3>Selecione uma conversa</h3></div>:!chat?<div className="empty"><button className="secondary" onClick={()=>{active.current=null;setSelected(null)}}><ArrowLeft size={17}/>Voltar</button><p>Carregando conversa…</p></div>:<>
    <header className="chat-head"><button className="icon-button mobile-back" aria-label="Voltar às conversas" onClick={()=>{active.current=null;setSelected(null);setChat(null)}}><ArrowLeft size={21}/></button><Identity name={chat.conversa.nome}/><div className="contact-info"><strong>{chat.conversa.nome}</strong><span>{phoneLabel(chat.conversa.telefone)}</span></div>{chat.conversa.lead_id&&<button className="secondary" onClick={()=>onOpenLead(chat.conversa.lead_id)}>Ver lead</button>}{!chat.conversa.responsavel_usuario_id&&<button className="primary" disabled={busy} onClick={()=>act(async()=>{await api.claimConversation(selected);await reload(selected);await refreshList()})}>Assumir</button>}</header>
    {selected&&<ErrorBox message={err}/>}<div ref={messageArea} className="messages-area">{chat.mais&&<button className="secondary older" disabled={busy} onClick={older}>Carregar mensagens anteriores</button>}{chat.mensagens.length?chat.mensagens.map(m=><div key={m.id} className={"bubble "+(m.direcao==="saida"?"out":"in")}><div>{m.texto}</div><footer>{formatDate(m.criado_em)}{m.direcao==="saida"&&<span title={statusText(m.situacao)}>{statusIcon(m.situacao)}{m.situacao==="incerto"||m.situacao==="pendente"||m.situacao==="falhou"?statusText(m.situacao):""}</span>}</footer></div>):<p className="chat-empty">Nenhuma mensagem nesta conversa.</p>}</div>
    {chat.canal_ativo===false?<div className="chat-footer">Histórico de outro canal. Abra uma nova conversa para enviar pelo canal Omni ativo.</div>:chat.pode_enviar?<form className="composer" onSubmit={send}><textarea aria-label="Mensagem" placeholder={channel?.conectado?"Digite sua mensagem…":"Conecte o WhatsApp para enviar"} maxLength={4000} rows={1} value={text} onChange={e=>setText(e.target.value)} disabled={busy||!channel?.conectado}/><button className="primary" aria-label="Enviar mensagem" disabled={busy||!text.trim()||!channel?.conectado}><Send size={19}/></button></form>:<div className="chat-footer">Assuma a conversa para iniciar o atendimento.</div>}
    </>}</section>
  </div></>
}
