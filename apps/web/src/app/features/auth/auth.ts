import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { finalize, Observable, tap } from 'rxjs';

export interface LoginRequest {
  username: string;
  password: string;
  device_name : string;
  client: string;
}

interface LoginResponse {
  token: string;
  token_type: 'Bearer';
  expires_at: string | null;
  user : User;
}

interface User{
    id: string;
    username: string;
    role: string;
}

@Injectable({ providedIn: 'root' })
export class Auth {
    private http = inject(HttpClient);
    private readonly tokenKey = 'access_token';

    getToken(): string | null {
        return sessionStorage.getItem(this.tokenKey);
    }

    clearToken(): void{
      sessionStorage.removeItem(this.tokenKey);
    } 

    login(credentials: LoginRequest): Observable<LoginResponse> {
        return this.http.post<LoginResponse>('/api/auth/login', credentials)
        .pipe(
        tap(response => {
          sessionStorage.setItem(this.tokenKey, response.token);
        }),
      );
    }

    checkStatus(): Observable<unknown> {
        return this.http.get<unknown>('/api/auth/me');
    }

    logout(): Observable<unknown> {
        return this.http.post<unknown>('/api/auth/logout', {})
        .pipe(
        finalize(() => {
          sessionStorage.removeItem(this.tokenKey);
        }),
      );
    }
}