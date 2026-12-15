import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { ChangeDetectorRef, Injectable, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';

export interface Place {id: number; name: string; address?: string}
export interface Session {
  user: {id: number; name: string; email: string; role: 'superadmin' | 'admin' | 'seller'; must_change_password: boolean};
  locations: Place[];
  location_id: number | null;
  permissions: string[];
}
export interface Brand {name: string; cover: string; headline: string; welcome: string; accent: string}
export interface Page<T = Row> {data: T[]; total: number; current_page: number; last_page: number}
export interface Row {[key: string]: any}
export interface Product extends Row {
  id: number; sku: string; name: string; category: string; color: string; size: string; description?: string;
  image?: string; price: number; min_price?: number; max_price?: number; promo_percent: number;
}
export const defaultBrand: Brand = {
  name: 'Angela’s', cover: '/media/tienda.webp', headline: 'Tu estilo, a tu manera.',
  welcome: 'Moda femenina en Tacna.', accent: '#503932',
};

@Injectable({ providedIn: 'root' })
export class Api {
  private readonly http = inject(HttpClient);
  readonly session = signal<Session | null>(null);
  readonly brand = signal(defaultBrand);
  readonly money = (amount: number | string | undefined | null) => new Intl.NumberFormat('es-PE', {style:'currency', currency:'PEN'}).format(Number(amount ?? 0) / 100);
  get<T = Row>(path: string, filter: Row = {}): Promise<T> {
    let params = new HttpParams();
    for (const [key, value] of Object.entries(filter)) {
      if (value !== '' && value != null) params = params.set(key, String(value));
    }
    return this.request(firstValueFrom(this.http.get<T>('/api/' + path, {params})));
  }
  post<T = Row>(path: string, body: unknown): Promise<T> {
    return this.request(firstValueFrom(this.http.post<T>('/api/' + path, body)));
  }
  delete<T = Row>(path: string): Promise<T> {
    return this.request(firstValueFrom(this.http.delete<T>('/api/' + path)));
  }
  async imageForm<T = Row>(path: string, fields: Row, file: File | undefined): Promise<T> {
    if (!file) return this.post<T>(path, fields);
    const form = new FormData();
    const add = (name: string, value: unknown) => {
      if (value != null && typeof value === 'object') {
        for (const [key, item] of Object.entries(value)) add(name + '[' + key + ']', item);
      } else if (value != null) form.append(name, typeof value === 'boolean' ? String(Number(value)) : String(value));
    };
    for (const [name, value] of Object.entries(fields)) add(name, value);
    form.append('image_file', file);
    return this.post<T>(path, form);
  }
  private async request<T>(request: Promise<T>): Promise<T> {
    try {
      return await request;
    } catch (e) {
      if (e instanceof HttpErrorResponse && e.status === 401) this.session.set(null);
      throw e;
    }
  }
}

export class Panel {
  readonly api = inject(Api);
  protected readonly changeDetector = inject(ChangeDetectorRef);
  error = '';
  notice = '';
  busy = false;
  get manager() { return this.api.session()?.user.role !== 'seller'; }
  get places() { return this.api.session()?.locations ?? []; }
  get station() { return this.api.session()?.location_id ?? null; }
  money = this.api.money;
  cents(value: unknown) { return Math.round(Number(value ?? 0) * 100); }
  async run(operation: () => Promise<void>) {
    if (this.busy) return;
    this.busy = true;
    this.error = '';
    this.notice = '';
    this.changeDetector.markForCheck();
    try {
      await operation();
    } catch (e) {
      this.error = message(e);
    } finally {
      this.busy = false;
      this.changeDetector.markForCheck();
    }
  }
}

export const kinds: Record<string, string> = {note:'Nota de venta', receipt:'Boleta electrónica', invoice:'Factura electrónica', credit:'Nota de crédito'};
export const states: Record<string, string> = {
  demo:'Demostración', ready:'Por enviar', processing:'En proceso', pending:'Pendiente de SUNAT', uncertain:'Por confirmar',
  rejected:'Rechazado', accepted:'Aceptado', cancelled:'Cancelado', requested:'Solicitado', sent:'Despachado', received:'Recibido',
};
export const roles: Record<string, string> = { superadmin:'Superadministrador', admin:'Administración', seller:'Ventas' };
export function message(e: unknown): string {
  if (!(e instanceof HttpErrorResponse)) return e instanceof Error ? e.message : 'No se pudo completar la operación.';
  if (e.status === 0) return 'No se pudo conectar con el servidor.';
  if (e.status === 419) return 'Tu sesión caducó. Recarga la página e inicia sesión de nuevo.';
  if (e.status >= 500) return 'El servidor tuvo un problema. Intenta nuevamente.';
  const list = Object.values(e.error?.errors ?? {}).flat().filter(x => typeof x === 'string');
  return list.length ? list.join(' ') : e.error?.message || 'No se pudo completar la operación.';
}
