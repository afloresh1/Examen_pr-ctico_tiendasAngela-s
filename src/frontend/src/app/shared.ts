import { Component, input, output } from '@angular/core';
import { Page } from './api';

@Component({
  selector:'ang-feedback',
  template:`
    @if (error()) {<p class="feedback danger" role="alert">{{error()}}</p>}
    @if (notice()) {<p class="feedback success" role="status">{{notice()}}</p>}
    @if (busy()) {<p class="feedback muted" role="status">Procesando…</p>}
  `,
})
export class Feedback {
  error = input('');
  notice = input('');
  busy = input(false);
}

@Component({
  selector:'ang-pages',
  template:`
    @if (page(); as result) {
      @if (result.last_page > 1) {
        <nav class="pagination" aria-label="Páginas">
          <button type="button" class="soft" [disabled]="result.current_page <= 1" (click)="change.emit(result.current_page - 1)">Anterior</button>
          <span>{{result.current_page}} / {{result.last_page}}</span>
          <button type="button" class="soft" [disabled]="result.current_page >= result.last_page" (click)="change.emit(result.current_page + 1)">Siguiente</button>
        </nav>
      }
    }
  `,
})
export class Pages {
  page = input<Page | null>(null);
  change = output<number>();
}
