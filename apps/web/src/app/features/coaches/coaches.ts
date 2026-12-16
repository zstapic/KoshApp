import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';

/** Trener (OpenAPI: Coach). */
export interface Coach {
  id: number;
  first_name: string;
  last_name: string;
  license_number: string;
  club: { id: number; name: string };
}

/** Podaci za unos/izmjenu (OpenAPI: CoachInput). */
export interface CoachInput {
  first_name: string;
  last_name: string;
  license_number: string;
  club_id: number | null;
}

@Injectable({ providedIn: 'root' })
export class Coaches {
  private http = inject(HttpClient);

  /** Backend po defaultu vraća 25 zapisa, pa se traži najviše dopušteno (100) da popis ne bude odrezan. */
  getAll(perPage = 100): Observable<{ data: Coach[] }> {
    const params = new HttpParams().set('per_page', perPage);
    return this.http.get<{ data: Coach[] }>('/api/coaches', { params });
  }

  getOne(id: number): Observable<{ data: Coach }> {
    return this.http.get<{ data: Coach }>(`/api/coaches/${id}`);
  }

  create(input: CoachInput): Observable<{ data: Coach }> {
    return this.http.post<{ data: Coach }>('/api/coaches', input);
  }

  update(id: number, input: CoachInput): Observable<{ data: Coach }> {
    return this.http.put<{ data: Coach }>(`/api/coaches/${id}`, input);
  }

  delete(id: number): Observable<void> {
    return this.http.delete<void>(`/api/coaches/${id}`);
  }
}
