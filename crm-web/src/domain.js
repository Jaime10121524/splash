export const STAGES = [
  { id: "novo", label: "Novo contato", color: "#64748b" },
  { id: "atendimento", label: "Em atendimento", color: "#2563eb" },
  { id: "negociacao", label: "Em negociação", color: "#7c3aed" },
  { id: "agendado", label: "Agendado", color: "#d97706" },
  { id: "nao_compareceu", label: "Não compareceu", color: "#c2410c" },
  { id: "compareceu", label: "Compareceu", color: "#0891b2" },
  { id: "venda", label: "Venda realizada", color: "#16803d" },
  { id: "perdido", label: "Perdido", color: "#9f1239" },
];
export const stageOf = (id) =>
  STAGES.find((stage) => stage.id === id) ?? STAGES[0];
export const canAccess = (user) =>
  (user?.groups ?? []).some((g) =>
    ["admin", "operador", "gerente", "corretor"].includes(g),
  );
export const initials = (name) =>
  String(name ?? "")
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0].toUpperCase())
    .join("") || "?";
export function phoneLabel(value) {
  const d = String(value ?? "").replace(/\D/g, "");
  if (d.startsWith("55") && [12, 13].includes(d.length)) {
    return "(" + d.slice(2, 4) + ") " + d.slice(4, -4) + "-" + d.slice(-4);
  }
  return d ? "+" + d : "—";
}
export function phoneInput(value) {
  const d = String(value ?? "").replace(/\D/g, "");
  return d.startsWith("55") && [12, 13].includes(d.length)
    ? phoneLabel(d)
    : d
      ? "+" + d
      : "";
}
export function normalizePhone(value) {
  const raw = String(value ?? "").trim();
  if (raw.length > 40 || !/^\+?[0-9 ().-]+$/.test(raw)) return null;
  let d = raw.replace(/\D/g, "");
  if (!raw.startsWith("+")) {
    if ([10, 11].includes(d.length)) d = "55" + d;
    else if (!d.startsWith("55") || ![12, 13].includes(d.length)) return null;
  }
  return /^[1-9][0-9]{7,14}$/.test(d) ? d : null;
}
export function summary(counts = {}) {
  const count = (id) => Number(counts[id] ?? 0) || 0;
  return {
    total: STAGES.reduce((sum, s) => sum + count(s.id), 0),
    inbox: count("novo") + count("atendimento"),
    agendados: count("agendado"),
    vendas: count("venda"),
  };
}
export function formatDate(date) {
  const d = new Date(String(date ?? "").replace(" ", "T"));
  return Number.isNaN(d.getTime())
    ? "—"
    : new Intl.DateTimeFormat("pt-BR", {
        dateStyle: "short",
        timeStyle: "short",
      }).format(d);
}
