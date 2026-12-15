import { Component, input, OnInit } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Brand, Panel, Page, Row, roles } from './api';
import { Feedback, Pages } from './shared';

const productDefaults = () => ({
  sku:'',name:'',description:'',category:'',size:'',color:'',model:'',material:'',season:'',image:'',
  price:0,cost:0,min_price:null,max_price:null,threshold:3,promo_percent:0,featured_size:false,active:true,public:true,
});
const staffDefaults = () => ({name:'',email:'',role:'seller',role_id:1,locations:[] as number[],active:true,reset_password:false});
const resources: Record<string,string> = {locations:'Puestos',payments:'Métodos de pago',providers:'Proveedores',attributes:'Atributos y categorías',roles:'Roles de ventas'};
const attributes: Record<string,string> = {category:'Categoría',size:'Talla',color:'Color',model:'Modelo',material:'Material',season:'Temporada'};
const permissions: Record<string,string> = {sales:'Ventas',inventory:'Inventario y alertas',transfers:'Traslados',reports:'Reportes'};

@Component({selector:'ang-admin',imports:[FormsModule,Feedback,Pages],templateUrl:'./admin.page.html'})
export class AdminPage extends Panel implements OnInit {
  section = input.required<string>();
  readonly resources = Object.entries(resources);
  readonly attributes = Object.entries(attributes);
  readonly attributeName = attributes;
  readonly permissions = Object.entries(permissions);
  readonly roles = roles;
  lookup = 'locations';
  grid: Page | null = null;
  rows: Row[] = [];
  providers: Row[] = [];
  options: Row[] = [];
  stations: Row[] = [];
  saleRoles: Row[] = [];
  filters = {location_id:'',q:'',category:'',size:'',color:''};
  settings: Row | null = null;
  product: Row = productDefaults();
  staff: Row = staffDefaults();
  item: Row = {name:'',active:true};
  editing = 0;
  showForm = false;
  file?: File;
  temporary = '';
  associations: Row[] = [];
  archiveId = 0;

  ngOnInit() {
    return this.run(async () => {
      if (this.section()==='products') {
        this.providers = await this.api.get<Row[]>('config/providers');
        this.options = await this.api.get<Row[]>('config/attributes');
      }
      if (this.section()==='staff') {
        this.stations = await this.api.get<Row[]>('config/locations');
        this.saleRoles = await this.api.get<Row[]>('config/roles');
      }
      await this.fetch();
    });
  }
  load(page = 1) {return this.run(async()=>this.fetch(page));}
  private async fetch(page = 1) {
    switch (this.section()) {
      case 'products':this.grid = await this.api.get<Page>('products',{...this.filters,page});break;
      case 'staff':this.rows = await this.api.get<Row[]>('staff',this.filters);break;
      case 'config':this.rows = await this.api.get<Row[]>('config/'+this.lookup);break;
      case 'appearance':this.settings = await this.api.get('settings');break;
    }
  }
  fileSelected(event: Event) {this.file=(event.target as HTMLInputElement).files?.[0];}
  editProduct(base?: Row, clone = false) {
    return this.run(async () => {
      this.editing = clone ? 0 : base?.['id'] ?? 0;
      this.file=undefined;
      this.showForm=true;
      this.product = base ? { ...productDefaults(), ...Object.fromEntries(Object.keys(productDefaults()).map(k=>[k,base[k]])) } : productDefaults();
      if (base) {
        for (const key of ['price','cost','min_price','max_price']) this.product[key]=base[key]==null ? null : base[key]/100;
        for (const key of ['active','public','featured_size']) this.product[key]=!!base[key];
        if (clone) {this.product['sku']='';this.product['name']=base['name']+' (copia)';this.product['image']=null;}
      }
      this.associations = base ? (await this.api.get<Row[]>('products/'+base['id']+'/providers'))
        .map(row=>({id:row['id'],acquisition_cost:Number(row['acquisition_cost'])/100})) : [];
    });
  }
  saveProduct() {
    return this.run(async () => {
      const data: Row = {...this.product};
      for (const key of ['price','cost','min_price','max_price']) data[key]=data[key]==null ? null : this.cents(data[key]);
      data['providers']=this.associations.map(row=>({id:row['id'],acquisition_cost:this.cents(row['acquisition_cost'])}));
      await this.api.imageForm('products'+(this.editing?'/'+this.editing:''),data,this.file);
      this.showForm=false;
      this.notice='Prenda guardada.';
      await this.fetch(this.grid?.current_page ?? 1);
    });
  }
  archive(id: number) {
    return this.run(async () => {
      await this.api.delete('products/'+id);
      this.archiveId=0;
      this.notice='Prenda archivada.';
      await this.fetch(this.grid?.current_page ?? 1);
    });
  }
  switchResource(value: string) {
    this.lookup=value;
    this.showForm=false;
    this.rows=[];
    void this.load();
  }
  editLookup(base?: Row) {
    this.editing=base?.['id'] ?? 0;
    this.showForm=true;
    const fields: Record<string,string[]> = {locations:['address','camera_url'],payments:['cash'],providers:['document','contact','notes'],attributes:['kind'],roles:['permissions']};
    this.item={name:base?.['name']??'',active:base ? !!base['active'] : true};
    for (const key of fields[this.lookup]) this.item[key]=base?.[key]??'';
    if (this.lookup==='attributes') this.item['kind'] ||= 'category';
    if (this.lookup==='payments') this.item['cash']=!!this.item['cash'];
    if (this.lookup==='roles') this.item['permissions']=typeof base?.['permissions']==='string' ? JSON.parse(base['permissions']) : base?.['permissions'] ?? [];
  }
  saveLookup() {
    return this.run(async()=>{
      await this.api.post('config/'+this.lookup+(this.editing?'/'+this.editing:''),this.item);
      this.showForm=false;
      this.notice='Configuración guardada.';
      await this.fetch();
    });
  }
  editStaff(base?: Row) {
    this.editing=base?.['id'] ?? 0;
    this.showForm=true;
    this.staff=base ? {...staffDefaults(),name:base['name'],email:base['email'],role:base['role'],
      role_id:base['role_id'],locations:[...base['locations']],active:!!base['active']} : staffDefaults();
  }
  saveStaff() {
    return this.run(async()=>{
      const result=await this.api.post('staff'+(this.editing?'/'+this.editing:''),this.staff);
      this.showForm=false;
      this.temporary=result['temporary_password']??'';
      this.notice='Cuenta guardada.';
      await this.fetch();
    });
  }
  toggle(list: Array<string | number>, key: string | number, set: boolean) {
    const current=list.indexOf(key);
    if (set && current===-1) list.push(key);
    if (!set && current!==-1) list.splice(current,1);
  }
  saveSettings() {
    return this.run(async()=>{
      const data=await this.api.imageForm<Brand>('settings',this.settings??{},this.file);
      this.api.brand.set(data);
      document.title=data.name;
      this.file=undefined;
      this.notice='Personalización aplicada.';
      await this.fetch();
    });
  }
}
