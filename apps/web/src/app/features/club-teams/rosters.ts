import { HttpClient, HttpParams } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { Observable } from 'rxjs';

// TODO: kad se napravi upravljanje sezonama (sljedeći sprint), sezona će se birati s popisa.
// Zasad u bazi postoji samo jedna sezona (2026/27) s id = 1.
export const SEASON_ID = 1;

/** Igrač (isti oblik kao u OpenAPI-ju za igrače / kadar). */
export interface RosterPlayer {
  id: number;
  first_name: string;
  last_name: string;
  date_of_birth: string;
  license_number: string | null;
  club: { id: number; name: string };
}

@Injectable({ providedIn: 'root' })
export class Rosters {
  private http = inject(HttpClient);

  private url(clubTeamId: number): string {
    return `/api/club-teams/${clubTeamId}/rosters/${SEASON_ID}/players`;
  }

  /** Igrači koji su trenutno u kadru selekcije. */
  getRoster(clubTeamId: number): Observable<{ data: RosterPlayer[] }> {
    return this.http.get<{ data: RosterPlayer[] }>(this.url(clubTeamId));
  }

  /** Svi igrači (za padajući popis); filtriramo ih po klubu u komponenti. */
  getAllPlayers(perPage = 100): Observable<{ data: RosterPlayer[] }> {
    const params = new HttpParams().set('per_page', perPage);
    return this.http.get<{ data: RosterPlayer[] }>('/api/players', { params });
  }

  add(clubTeamId: number, playerId: number): Observable<{ data: RosterPlayer }> {
    return this.http.post<{ data: RosterPlayer }>(this.url(clubTeamId), { player_id: playerId });
  }

  remove(clubTeamId: number, playerId: number): Observable<void> {
    return this.http.delete<void>(`${this.url(clubTeamId)}/${playerId}`);
  }
}