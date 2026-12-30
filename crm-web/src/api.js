export class ApiError extends Error {
  constructor(message, status) {
    super(message);
    this.status = status;
  }
}
export async function request(path, options = {}) {
  const response = await fetch("/api" + path, {
    credentials: "same-origin",
    cache: "no-store",
    ...options,
    headers: { Accept: "application/json", ...(options.headers ?? {}) },
  });
  const type = response.headers.get("content-type") ?? "";
  if (!type.includes("application/json"))
    throw new ApiError(
      "O servidor não retornou uma resposta válida.",
      response.status,
    );
  const data = await response.json();
  if (!response.ok)
    throw new ApiError(
      data.message ?? "Não foi possível concluir a operação.",
      response.status,
    );
  return data;
}
export const getSession = () => request("/session");
async function postNow(path, payload, sessionRequired = true) {
  const current = await getSession();
  if (sessionRequired && !current.authenticated)
    throw new ApiError("Sua sessão expirou.", 401);
  if (!current.csrf?.header || !current.csrf?.hash)
    throw new ApiError("Não foi possível validar a sessão.", 403);
  return request(path, {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      [current.csrf.header]: current.csrf.hash,
    },
    body: JSON.stringify(payload),
  });
}
let writeQueue = Promise.resolve();
export function post(path, payload, sessionRequired = true) {
  const work = writeQueue.then(() => postNow(path, payload, sessionRequired));
  writeQueue = work.catch(() => {});
  return work;
}
export const api = {
  session: getSession,
  zapi:()=>request("/crm/zapi"),
  saveZapi:data=>post("/crm/zapi/config",data),
  zapiAction:op=>post("/crm/zapi/action/"+op,{}),
  conversations:({q="",page=1}={})=>request("/crm/conversas?"+new URLSearchParams({q,page})),
  messages:(id,before=0)=>request("/crm/conversas/"+encodeURIComponent(id)+"/mensagens?before="+before),
  startConversation:data=>post("/crm/conversas",data),
  claimConversation:id=>post("/crm/conversas/"+encodeURIComponent(id)+"/assumir",{}),
  readConversation:(id,last)=>post("/crm/conversas/"+encodeURIComponent(id)+"/ler",{ultima_id:last}),
  sendText:(id,data)=>post("/crm/conversas/"+encodeURIComponent(id)+"/enviar",data),

  login: (username, password) =>
    post("/session/login", { username, password }, false),
  logout: () => post("/session/logout", {}),
  list: ({ q = "", etapa = "", page = 1, limit = 30, signal } = {}) =>
    request("/crm/leads?" + new URLSearchParams({ q, etapa, page, limit }), {
      signal,
    }),
  detail: (id) => request("/crm/leads/" + encodeURIComponent(id)),
  create: (data) => post("/crm/leads", data),
  update: (id, data) => post("/crm/leads/" + encodeURIComponent(id), data),
};
