import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';

/** Selekcija kluba (OpenAPI: ClubTeam), npr. "KK Varaždin U15". */
export interface ClubTeam {
  id: number;
  name: string;
  club: { id: number; name: string };
  category: { id: number; name: string };
}

/** Podaci za unos/izmjenu (OpenAPI: ClubTeamInput). */
export interface ClubTeamInput {
  name: string;
  club_id: number | null;
  category_id: number | null;
}

@Injectable({ providedIn: 'root' })
export class ClubTeams {
  private http = inject(HttpClient);

  getAll(perPage = 100): Observable<{ data: ClubTeam[] }> {
    const params = new HttpParams().set('per_page', perPage);
    return this.http.get<{ data: ClubTeam[] }>('/api/club-teams', { params });
  }

  getOne(id: number): Observable<{ data: ClubTeam }> {
    return this.http.get<{ data: ClubTeam }>(`/api/club-teams/${id}`);
  }

  create(input: ClubTeamInput): Observable<{ data: ClubTeam }> {
    return this.http.post<{ data: ClubTeam }>('/api/club-teams', input);
  }

  update(id: number, input: ClubTeamInput): Observable<{ data: ClubTeam }> {
    return this.http.put<{ data: ClubTeam }>(`/api/club-teams/${id}`, input);
  }

  delete(id: number): Observable<void> {
    return this.http.delete<void>(`/api/club-teams/${id}`);
  }
}