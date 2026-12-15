import { Component, HostListener, OnInit, effect } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Panel, Page, Product, Session, roles, message } from './api';
import { Feedback, Pages } from './shared';
import { SalesPage } from './sales.page';
import { OperationsPage } from './operations.page';
import { AdminPage } from './admin.page';
import { ReportsPage } from './reports.page';

interface Link {key: string; label: string; icon: string}
const sections: Link[] = [
  {key:'pos',label:'Registrar venta',icon:'＋'},{key:'sales',label:'Historial de ventas',icon:'▤'},
  {key:'inventory',label:'Inventario',icon:'▦'},{key:'transfers',label:'Traslados',icon:'⇄'},
  {key:'cash',label:'Caja',icon:'▣'},{key:'alerts',label:'Alertas de stock',icon:'◇'},
  {key:'reports',label:'Reportes',icon:'▥'},{key:'products',label:'Prendas y catálogo',icon:'◫'},
  {key:'movements',label:'Movimientos',icon:'≋'},{key:'staff',label:'Trabajadores',icon:'♙'},
  {key:'config',label:'Configuración',icon:'⚙'},{key:'appearance',label:'Personalización',icon:'✧'},
  {key:'audit',label:'Auditoría',icon:'◎'},{key:'cameras',label:'Cámaras',icon:'◉'},
];

@Component({
  selector:'angela-app',
  imports:[FormsModule, Feedback, Pages, SalesPage, OperationsPage, AdminPage, ReportsPage],
  templateUrl:'./app.component.html',
})
export class AppComponent extends Panel implements OnInit {
  constructor() {
    super();
    effect(() => {
      if (!this.api.session() && this.ready && !['home','catalog','login'].includes(this.section)) {
        this.go('login');
      }
    });
  }
  section = 'home';
  drawer = false;
  ready = false;
  catalog: Page<Product> | null = null;
  filters = {q:'',category:'',size:'',color:''};
  login = {email:'',password:''};
  passwords = {current_password:'',password:'',password_confirmation:''};
  readonly roles = roles;
  readonly MathRound = Math.round;
  readonly publicLinks: Link[] = [{key:'home',label:'Inicio',icon:'⌂'},{key:'catalog',label:'Colección',icon:'◫'}];
  get session() { return this.api.session(); }
  get brand() { return this.api.brand(); }
  get links() {
    const s = this.session;
    if (!s || s.user.must_change_password) return [];
    const p = s.permissions;
    return sections.filter(link => {
      switch (link.key) {
        case 'pos': case 'sales': return p.includes('sales');
        case 'alerts': case 'inventory': return p.includes('inventory');
        case 'transfers': return p.includes('transfers');
        case 'reports': return p.includes('reports');
        case 'cash': return true;
        case 'staff': return s.user.role === 'superadmin';
        default: return this.manager;
      }
    });
  }
  get title() {
    return this.links.find(x=>x.key === this.section)?.label ?? ({station:'Cambiar de puesto',password:'Cambiar contraseña'} as Record<string,string>)[this.section] ?? '';
  }
  get locationName() {return this.session?.locations.find(x => x.id === this.session?.location_id)?.name ?? 'Sin puesto seleccionado';}
  get activeWork() {return !!this.session && !['home','login','catalog'].includes(this.section);}
  get mode() {return this.section === 'login' ? 'blur' : this.section === 'home' ? 'hero' : 'washed';}

  async ngOnInit() {
    this.api.get<typeof this.brand>('public/settings').then(x => this.setBrand(x)).catch(() => {});
    try { this.api.session.set(await this.api.get<Session>('session')); } catch { /* La portada es pública. */ }
    this.ready = true;
    this.route();
    this.changeDetector.markForCheck();
  }
  @HostListener('window:hashchange') route() {
    const raw = location.hash.slice(1);
    if (this.session?.user.must_change_password) {
      this.section = 'password';
    } else if (raw === 'catalog' || raw === 'login' && !this.session) {
      this.section = raw;
    } else if (this.session && (this.links.some(x=>x.key === raw) || ['password','station'].includes(raw))) {
      this.section = raw;
    } else {
      this.section = 'home';
    }
    this.drawer = false;
    this.error = '';
    this.notice = '';
    if (this.section === 'catalog') void this.loadCatalog();
    if (this.section === 'login') void this.api.get('csrf').catch(e=>{
      this.error=message(e);
      this.changeDetector.markForCheck();
    });
  }
  go(key: string) {
    if (location.hash === '#' + key || (!location.hash && key === 'home')) this.route();
    else location.hash = key;
  }
  async loadCatalog(page = 1) {
    await this.run(async () => { this.catalog = await this.api.get<Page<Product>>('public/catalog',{...this.filters,page}); });
  }
  async signIn() {
    await this.run(async () => {
      await this.api.get('csrf');
      const s = await this.api.post<Session>('login', this.login);
      this.api.session.set(s);
      this.login.password = '';
      this.go(s.user.must_change_password ? 'password' : 'home');
    });
  }
  async signOut() {
    await this.run(async () => {
      await this.api.post('logout',{});
      this.api.session.set(null);
      this.go('home');
    });
  }
  async chooseStation(event: Event) {
    const id = Number((event.target as HTMLSelectElement).value);
    if (!id) return;
    await this.run(async () => {
      this.api.session.set(await this.api.post<Session>('station',{location_id:id}));
      if (this.section === 'station') this.go('home');
    });
  }
  async changePassword() {
    await this.run(async () => {
      this.api.session.set(await this.api.post<Session>('password',this.passwords));
      this.passwords = {current_password:'',password:'',password_confirmation:''};
      this.go('home');
    });
  }
  private setBrand(brand: typeof this.brand) {
    this.api.brand.set(brand);
    document.title = brand.name;
  }
}
