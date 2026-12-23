import {apiRequest} from './api';

export type VoucherConfig = {
  cafe_manha_ativo: boolean;
  cafe_manha_inicio: string;
  cafe_manha_fim: string;
  cafe_manha_texto: string | null;
};

const endpoint='mobile/agendamentos/configuracao-voucher';
const time=/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/;
export function validVoucherTimes(start:string,end:string):boolean {
  return time.test(start)&&time.test(end)&&start<end;
}
function checked(response:{configuracao:VoucherConfig}):VoucherConfig {
  const config=response?.configuracao;
  if(!config || typeof config.cafe_manha_ativo!=='boolean'
    || !validVoucherTimes(config.cafe_manha_inicio,config.cafe_manha_fim)
    || (config.cafe_manha_ativo ? typeof config.cafe_manha_texto!=='string'||!config.cafe_manha_texto.trim()
      : config.cafe_manha_texto!==null)) throw new Error('Configuração do voucher inválida. Atualize o servidor.');
  return config;
}
export async function getVoucherConfig(token:string):Promise<VoucherConfig> {
  return checked(await apiRequest<{configuracao:VoucherConfig}>(endpoint,{token}));
}
export async function saveVoucherConfig(token:string,config:VoucherConfig):Promise<VoucherConfig> {
  const {cafe_manha_ativo,cafe_manha_inicio,cafe_manha_fim}=config;
  return checked(await apiRequest<{configuracao:VoucherConfig}>(endpoint,{
    method:'POST',token,body:{cafe_manha_ativo,cafe_manha_inicio,cafe_manha_fim},
  }));
}
