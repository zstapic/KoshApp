import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';


export interface Hall {
  id:number;
  name: string;
  location: string;
}

export interface HallInput {
  name: string;
  location: string;
}

@Injectable({ providedIn: 'root' })
export class Halls {
  private http = inject(HttpClient);

  getAll(): Observable<{ data: Hall[] }> {
    return this.http.get<{ data: Hall[] }>('/api/halls');
  }

  getOne(id: number): Observable<{ data: Hall }> {
    return this.http.get<{ data: Hall }>(`/api/halls/${id}`);
  }

  create(input: HallInput): Observable<{ data: Hall }> {
    return this.http.post<{ data: Hall }>('/api/halls', input);
  }

  update(id: number, input: HallInput): Observable<{ data: Hall }> {
    return this.http.put<{ data: Hall }>(`/api/halls/${id}`, input);
  }

  delete(id: number): Observable<void> {
    return this.http.delete<void>(`/api/halls/${id}`);
  }
}