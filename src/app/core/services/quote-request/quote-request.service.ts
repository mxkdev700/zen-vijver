import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, map } from 'rxjs';

export interface QuoteRequestPayload {
  name: string;
  email: string;
  phone: string;
  projectType: string;
  location: string;
  details: string;
}

interface QuoteRequestResponse {
  ok: boolean;
  error?: string;
}

@Injectable({ providedIn: 'root' })
export class QuoteRequestService {
  private readonly http = inject(HttpClient);

  submit(payload: QuoteRequestPayload): Observable<void> {
    return this.http.post<QuoteRequestResponse>('/api/quote.php', payload).pipe(
      map((response) => {
        if (!response?.ok) {
          throw new Error(response?.error || 'Quote request failed');
        }
      }),
    );
  }
}
