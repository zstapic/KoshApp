import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';


export interface User {
  id:number;
  username: string;
  role: string;
  active: number;
}

export interface UserInput {
  username: string;
  role: string | null;
  active: number;
  password?: string;
}

@Injectable({ providedIn: 'root' })
export class Users {
  private http = inject(HttpClient);

  getAll(): Observable<{ data: User[] }> {
    return this.http.get<{ data: User[] }>('/api/users');
  }

  getOne(id: number): Observable<{ data: User }> {
    return this.http.get<{ data: User }>(`/api/user/${id}`);
  }

  create(input: UserInput): Observable<{ data: User }> {
    return this.http.post<{ data: User }>('/api/users', input);
  }

  update(id: number, input: UserInput): Observable<{ data: User }> {
    return this.http.put<{ data: User }>(`/api/user/${id}`, input);
  }

  updateBl(id: number, input: UserInput): Observable<{ data: User }> {
    return this.http.put<{ data: User }>(`/api/users/${id}`, input);
  }

  delete(id: number): Observable<void> {
    return this.http.delete<void>(`/api/user/${id}`);
  }
}