import { Component, input, OnInit } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Panel, Page, Place, Row, states } from './api';
import { Feedback, Pages } from './shared';

@Component({
  selector:'ang-operations', imports:[FormsModule,Feedback,Pages], templateUrl:'./operations.page.html',
})
export class OperationsPage extends Panel implements OnInit {
  section = input.required<string>();
  grid: Page | null = null;
  sourceStock: Page | null = null;
  sourcePlaces: Place[] = [];
  providers: Row[] = [];
  cash: Row | null = null;
  filters = {location_id:'',q:'',category:'',size:'',color:'',from:'',to:''};
  change = {location_id:0,product_id:0,kind:'entry',quantity:1,reason:'',provider_id:0,cost:null as number | null};
  transfer = {from_id:0,to_id:0,product_id:0,quantity:1};
  managingTransfer: Row | null = null;
  received = 0;
  reason = '';
  cashForm = {location_id:0,opening:0,counted:0,kind:'expense',amount:0,reason:''};
  readonly labels = states;
  readonly types: Record<string,string> = {entry:'Ingreso',adjustment:'Ajuste',sale:'Venta',reversal:'Reversión',
    transfer_in:'Traslado recibido',transfer_out:'Traslado enviado',expense:'Gasto',income:'Ingreso',outflow:'Egreso'};
  get superadmin() {return this.api.session()?.user.role === 'superadmin';}
  print() {window.print();}
  async ngOnInit() {
    this.cashForm.location_id = this.station ?? this.places[0]?.id ?? 0;
    this.change.location_id = this.station ?? this.places[0]?.id ?? 0;
    this.transfer.to_id = this.station ?? 0;
    await this.run(async () => {
      if (this.section()==='inventory' && this.manager) this.providers = await this.api.get<Row[]>('config/providers');
      if (this.section()==='transfers' && (this.station || this.manager)) this.sourcePlaces = await this.api.get<Place[]>('transfer-places');
      await this.fetch();
    });
  }
  search(page = 1) {return this.run(async () => this.fetch(page));}
  private async fetch(page = 1) {
    if (this.section()==='cash') {
      this.cash = await this.api.get('cash',{location_id:this.cashForm.location_id || null,from:this.filters.from,to:this.filters.to,page});
      return;
    }
    this.grid = await this.api.get<Page>(this.section(),{...this.filters,page});
  }
  chooseStock(row: Row) {
    this.change.product_id = row['id'];
    this.change.location_id = row['location_id'];
  }
  updateStock() {
    return this.run(async () => {
      const {cost,provider_id,...fields} = this.change;
      await this.api.post('inventory',{...fields,provider_id:provider_id || null,acquisition_cost:cost==null ? null : this.cents(cost)});
      this.change.reason='';
      this.notice='Inventario actualizado.';
      await this.fetch();
    });
  }
  findOrigin(page = 1) {
    return this.run(async () => {
      this.sourceStock = this.transfer.from_id
        ? await this.api.get<Page>('transfer-stock',{location_id:this.transfer.from_id,q:this.filters.q,page})
        : null;
    });
  }
  selectOrigin(row: Row) {
    this.transfer.product_id = row['id'];
    this.transfer.quantity = 1;
  }
  requestTransfer() {
    return this.run(async () => {
      await this.api.post('transfers',this.transfer);
      this.notice='Traslado solicitado. El puesto de origen puede despacharlo.';
      this.transfer.product_id=0;
      await this.fetch();
    });
  }
  manage(t: Row) {this.managingTransfer=t; this.received=t['quantity']; this.reason='';}
  transferAction(op: string) {
    return this.run(async () => {
      if (!this.managingTransfer) return;
      await this.api.post('transfers/'+this.managingTransfer['id']+'/'+op,{received:this.received,reason:this.reason});
      this.managingTransfer=null;
      this.notice='Traslado actualizado.';
      await this.fetch();
    });
  }
  commitCash(op: 'open' | 'close' | 'entry') {
    return this.run(async () => {
      const {location_id,opening,counted,kind,amount,reason}=this.cashForm;
      const fields = op==='open' ? {opening:this.cents(opening)} : op==='close' ? {counted:this.cents(counted)} :
        {kind,amount:this.cents(amount),reason};
      await this.api.post('cash/'+op,{location_id,...fields});
      this.cashForm.reason='';
      this.cashForm.amount=0;
      this.notice=op==='open'?'Caja abierta.':op==='close'?'Caja cerrada.':'Movimiento registrado.';
      await this.fetch();
    });
  }
}
