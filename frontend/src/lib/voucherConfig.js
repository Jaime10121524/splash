import { comercialGet, comercialPost } from './comercialApi.js'

const endpoint='/api/agendamentos/configuracao-voucher'

export function validateVoucherConfig(response) {
  const config=response?.configuracao
  const time=/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/
  if(!config || typeof config.cafe_manha_ativo!=='boolean'
    || !time.test(config.cafe_manha_inicio) || !time.test(config.cafe_manha_fim)
    || config.cafe_manha_inicio>=config.cafe_manha_fim
    || (config.cafe_manha_ativo ? typeof config.cafe_manha_texto!=='string'||!config.cafe_manha_texto.trim()
      : config.cafe_manha_texto!==null)) throw new Error('Configuração do voucher inválida. Atualize o servidor.')
  return config
}
export async function getVoucherConfig() {
  return validateVoucherConfig(await comercialGet(endpoint))
}
export async function saveVoucherConfig(config) {
  const {cafe_manha_ativo,cafe_manha_inicio,cafe_manha_fim}=config
  return validateVoucherConfig(await comercialPost(endpoint,{cafe_manha_ativo,cafe_manha_inicio,cafe_manha_fim}))
}
