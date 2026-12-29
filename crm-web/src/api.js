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
export async function post(path, payload, sessionRequired = true) {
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
export const api = {
  session: getSession,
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
