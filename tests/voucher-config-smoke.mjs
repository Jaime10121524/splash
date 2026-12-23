// Execute: node --experimental-vm-modules tests/voucher-config-smoke.mjs (Node >=22.13).
// Testa a geração real do texto/PNG web com Canvas simulado e o texto do app.
import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'
import {SourceTextModule,SyntheticModule,createContext} from 'node:vm'
import {stripTypeScriptTypes} from 'node:module'

const read=p=>readFileSync(new URL('../'+p,import.meta.url),'utf8')
const booking={id:18,qr_token:'f'.repeat(64),nome_completo:'Cliente teste',telefone:'21999999999',data_visita:'2026-12-27',quantidade_pessoas:3,captador_nome:'Corretor teste'}
const printed=[]
let config={cafe_manha_ativo:false,cafe_manha_inicio:'08:00',cafe_manha_fim:'10:00',cafe_manha_texto:null}
let fail=false
const ctx={
  beginPath(){},roundRect(){},fill(){},fillRect(){},drawImage(){},
  fillText(value){printed.push(value)},measureText(s){return{width:s.length*12}},
  createLinearGradient(){return{addColorStop(){}}}
}
const context=createContext({
  document:{createElement(){return{getContext:()=>ctx,toDataURL:()=>'image/png'}}},
  Image:class{set src(value){this.onload()}},
  console
})
const api=new SyntheticModule(['comercialGet','comercialPost'],function(){
  this.setExport('comercialGet',async()=>{if(fail)throw new Error('Offline');return{configuracao:config}})
  this.setExport('comercialPost',async()=>({configuracao:config}))
},{context})
const qr=new SyntheticModule(['default'],function(){
  this.setExport('default',{toDataURL:async value=>{assert.equal(value,'SPLASH:AG:1:'+booking.qr_token);return 'qr'}})
},{context})
const cfg=new SourceTextModule(read('frontend/src/lib/voucherConfig.js'),{context})
const web=new SourceTextModule(read('frontend/src/lib/agendamentoQr.js'),{context})
await web.link(specifier=>({
  './voucherConfig.js':cfg,'./comercialApi.js':api,'qrcode':qr,
})[specifier])
await web.evaluate()
const mobileSrc=read('mobile/src/components/BookingInvite.tsx')
const pure=mobileSrc.slice(mobileSrc.indexOf('const benefits ='),mobileSrc.indexOf('export default function BookingInvite'))
const mobile=new SourceTextModule(stripTypeScriptTypes(pure+'\nexport {benefits,whatsAppMessage};'),{context})
await mobile.link(()=>{throw new Error('Importação inesperada')})
await mobile.evaluate()
for(const enabled of [false,true,false]){
  config={cafe_manha_ativo:enabled,cafe_manha_inicio:'08:30',cafe_manha_fim:'09:45',cafe_manha_texto:enabled?'Café da manhã das 08:30 às 09:45':null}
  printed.length=0
  await web.namespace.conviteImagem(booking)
  const viaWeb=decodeURIComponent((await web.namespace.linkWhatsAppAgendamento(booking)).split('?text=')[1])
  const viaMobile=mobile.namespace.whatsAppMessage(booking,'27/12/2026',config)
  const actuals=[viaWeb,viaMobile,printed.join('\n'),mobile.namespace.benefits(config).join('\n')]
  for(const actual of actuals){
    assert.equal(actual.includes('Café da manhã'),enabled)
    assert.equal(actual.includes('08:30 às 09:45'),enabled)
    assert.match(actual,/Tour/)
    assert.doesNotMatch(actual,/chega até as 10h|chegando até as 10 horas/)
  }
  assert.match(viaWeb,/Cliente teste/)
  assert.match(viaMobile,/Cliente teste/)
}
fail=true
await assert.rejects(web.namespace.conviteImagem(booking),/Offline/)
await assert.rejects(web.namespace.linkWhatsAppAgendamento(booking),/Offline/)
fail=false
config={...config,cafe_manha_inicio:'12:00'}
await assert.rejects(web.namespace.linkWhatsAppAgendamento(booking),/inválida/)
console.log('OK: café desligado, ligado com horários, desligado novamente; web e app; QR intacto; falhas de configuração/rede.')
