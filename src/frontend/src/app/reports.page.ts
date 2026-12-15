import { Component, input, OnInit } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Panel, Page, Row } from './api';
import { Feedback, Pages } from './shared';

@Component({selector:'ang-reports', imports:[FormsModule,Feedback,Pages], templateUrl:'./reports.page.html'})
export class ReportsPage extends Panel implements OnInit {
  section = input.required<string>();
  data: Row = {};
  audit: Page | null = null;
  staff: Row[] = [];
  cameras: Row[] = [];
  filters = {location_id:'',q:'',user_id:'',product_id:'',from:'',to:''};
  readonly actions: Record<string,string> = {
    'access.failed':'Intento fallido de acceso','access.login':'Inicio de sesión','access.logout':'Cierre de sesión','access.password':'Cambio de contraseña',
    'access.station':'Cambio de puesto','cash.opened':'Apertura de caja','cash.closed':'Cierre de caja','cash.entry':'Movimiento de caja',
    'sale.registered':'Venta registrada','sale.cancelled':'Venta revertida','sale.credit_requested':'Nota de crédito solicitada','sale.unusual_price':'Precio fuera de rango',
  };
  async ngOnInit() {
    await this.run(async()=> {
      if ((this.section()==='audit' || this.section()==='reports') && this.manager) {
        this.staff = (await this.api.get('options'))['staff'];
      }
      await this.fetch();
    });
  }
  load(page = 1) {return this.run(async()=> this.fetch(page));}
  private async fetch(page = 1) {
    if (this.section()==='audit') this.audit = await this.api.get<Page>('audit',{...this.filters,page});
    else if (this.section()==='cameras') this.cameras = await this.api.get<Row[]>('cameras');
    else {
      this.data = await this.api.get(this.section(),this.filters);
      if (this.section()==='reports') {
        this.filters.from=this.data['from'];
        this.filters.to=this.data['to'];
      }
    }
  }
  width(units: number) {return 100 * Number(units) / Number(this.data['top']?.[0]?.units || 1);}
  print() {window.print();}
  csv() {
    const rows: unknown[][] = [['Puesto','Vendedor','Ventas','Importe (PEN)']];
    for(const row of this.data['performance'] ?? []) rows.push([row.location,row.seller,row.transactions,(Number(row.total)/100).toFixed(2)]);
    const csv=rows.map(row=>row.map(value=>{
      let text=String(value ?? '');
      if (/^[=+\-@\t\r\n]/.test(text)) text="'"+text;
      return '"'+text.replaceAll('"','""')+'"';
    }).join(',')).join('\r\n');
    const url=URL.createObjectURL(new Blob(['\uFEFF',csv],{type:'text/csv;charset=utf-8'}));
    const a=document.createElement('a');a.href=url;a.download='desempeno-'+this.filters.from+'-'+this.filters.to+'.csv';a.click();
    setTimeout(()=>URL.revokeObjectURL(url),1000);
  }
}
