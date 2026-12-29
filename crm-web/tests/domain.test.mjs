import test from "node:test";
import assert from "node:assert/strict";
import {
  STAGES,
  summary,
  normalizePhone,
  phoneLabel,
  phoneInput,
  canAccess,
  initials,
} from "../src/domain.js";
test("etapas únicas", () =>
  assert.equal(new Set(STAGES.map((s) => s.id)).size, 8));
test("normaliza telefones do Brasil e internacionais", () => {
  assert.equal(normalizePhone("(98) 99999-1234"), "5598999991234");
  assert.equal(normalizePhone("5598999991234"), "5598999991234");
  assert.equal(normalizePhone("+1 (212) 555-0123"), "12125550123");
  assert.equal(normalizePhone("não é telefone"), null);
  assert.equal(normalizePhone("123"), null);
  assert.equal(normalizePhone("0000000000<script>"), null);
});
test("edição preserva telefone internacional", () =>
  assert.equal(normalizePhone(phoneInput("12125550123")), "12125550123"));
test("exibição de telefone brasileiro", () =>
  assert.equal(phoneLabel("5598999991234"), "(98) 99999-1234"));
test("contagem agrega somente etapas válidas", () =>
  assert.deepEqual(
    summary({ novo: 2, atendimento: 3, agendado: "4", venda: 1, outra: 100 }),
    { total: 10, inbox: 5, agendados: 4, vendas: 1 },
  ));
test("o acesso à UI respeita grupos existentes", () => {
  assert.equal(canAccess({ groups: ["admin"] }), true);
  assert.equal(canAccess({ groups: ["operador"] }), true);
  assert.equal(canAccess({ groups: ["vendedor"] }), false);
  assert.equal(canAccess(null), false);
});
test("iniciais toleram valores vazios", () => {
  assert.equal(initials("  Ana Maria "), "AM");
  assert.equal(initials(null), "?");
});
