import { Component, input, OnInit } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Panel, Page, Product, Row, kinds, states } from './api';
import { Feedback, Pages } from './shared';

interface Line { product: Product; quantity: number; sol: number }
interface Detail { sale: Row; items: Row[]; documents: Row[] }

@Component({
  selector:'ang-sales', imports:[FormsModule,Feedback,Pages], templateUrl:'./sales.page.html',
})
export class SalesPage extends Panel implements OnInit {
  section = input.required<string>();
  results: Page<Product> | null = null;
  history: Page | null = null;
  filters = {location_id:'',q:'',from:'',to:'',user_id:'',payment_method_id:''};
  methods: Row[] = [];
  staff: Row[] = [];
  lines: Line[] = [];
  detail: Detail | null = null;
  type = 'receipt';
  pay = 0;
  discountType = 'none';
  discount = 0;
  query = '';
  customer = {doc_type:'',document:'',name:'',address:''};
  reason = '';
  requestId = this.uuid();
  readonly kinds = kinds;
  readonly states = states;
  readonly print = () => window.print();

  async ngOnInit() {
    await this.run(async () => {
      const options = await this.api.get('options');
      this.methods = options['payments'];
      this.staff = options['staff'];
      this.pay = this.methods[0]?.['id'] ?? 0;
      if (this.section() === 'sales') await this.fetchHistory(1);
      else if (this.station) await this.fetchProducts(1);
    });
  }

  get base() {
    return this.lines.reduce((sum,l)=> {
      const gross = this.cents(l.sol) * Number(l.quantity || 0);
      return sum + gross - Math.round(gross * Number(l.product.promo_percent) / 100);
    },0);
  }
  get total() {
    const manual = this.discountType === 'percent' ? Math.round(this.base * this.discount / 100)
      : this.discountType === 'fixed' ? this.cents(this.discount) : 0;
    return this.base - manual;
  }
  get hasCustomer() {return this.type === 'invoice' || this.type === 'receipt' && this.total > 70000;}
  get canCorrect() {return this.manager && this.detail && !this.detail.sale['cancelled_at'];}

  setType(type: string) {
    this.type = type;
    if (type === 'invoice') this.customer.doc_type = 'ruc';
  }
  async products(page = 1) {await this.run(async () => this.fetchProducts(page));}
  async sales(page = 1) {await this.run(async () => this.fetchHistory(page));}
  private async fetchProducts(page: number) {
    this.results = await this.api.get<Page<Product>>('sale-stock',{location_id:this.station,q:this.query,page});
  }
  private async fetchHistory(page: number) {
    this.history = await this.api.get<Page>('sales',{...this.filters,page});
  }
  add(p: Product) {
    const line = this.lines.find(l=>l.product.id===p.id);
    if (line) {
      if (line.quantity < p['available']) line.quantity++;
      return;
    }
    this.lines = [...this.lines,{product:p,quantity:1,sol:p.price/100}];
  }
  remove(id: number) {this.lines = this.lines.filter(l=>l.product.id!==id);}
  async submit() {
    await this.run(async () => {
      const data = {request_id:this.requestId,kind:this.type,payment_method_id:this.pay,discount_type:this.discountType,
        discount_value:this.discountType === 'fixed' ? this.cents(this.discount) : Number(this.discount),
        customer:this.customer.doc_type ? this.customer : null,
        items:this.lines.map(l=>({product_id:l.product.id,quantity:Number(l.quantity),unit_price:this.cents(l.sol)}))};
      this.detail = await this.api.post<Detail>('sales',data);
      this.lines = [];
      this.discount = 0;
      this.customer = {doc_type:this.type==='invoice'?'ruc':'',document:'',name:'',address:''};
      this.requestId = this.uuid();
      this.notice = 'Venta registrada.';
      await this.fetchProducts(this.results?.current_page ?? 1);
    });
  }
  lookup() {
    return this.run(async () => {
      const rows = await this.api.get<Row[]>('customers',{document:this.customer.document});
      const match = rows.find(x=>x['doc_type']===this.customer.doc_type);
      if (!match) {this.notice='Sin coincidencias autorizadas. Completa los datos del cliente.'; return;}
      this.customer.name = match['name'];
      this.customer.address = match['address'] ?? '';
      this.notice = 'Cliente encontrado.';
    });
  }
  open(id: number) {return this.run(async () => {this.detail = await this.api.get<Detail>('sales/'+id); this.reason='';});}
  check(id: number) {
    return this.run(async () => {this.detail = await this.api.post<Detail>('documents/'+id+'/check',{}); this.notice='Estado del comprobante consultado.';});
  }
  reverse() {
    return this.run(async () => {
      if (!this.detail) return;
      const id = this.detail.sale['id'];
      const response = await this.api.post('sales/'+id+'/reverse',{reason:this.reason});
      this.detail = await this.api.get<Detail>('sales/'+id);
      if (this.section()==='sales') await this.fetchHistory(this.history?.current_page ?? 1);
      this.notice = response['state']==='cancelled' ? 'Venta revertida. El inventario fue actualizado.' :
        'Estado de la nota de crédito: '+(states[response['state']] ?? response['state'])+'. Cuando esté aceptada, confirma la reversión.';
    });
  }
  private uuid(): string {
    return Array.from(crypto.getRandomValues(new Uint8Array(16)), (n,i) =>
      ((i===6 ? (n&15)|64 : i===8 ? (n&63)|128 : n)).toString(16).padStart(2,'0'))
      .join('').replace(/^(........)(....)(....)(....)(............)$/,'$1-$2-$3-$4-$5');
  }
}
