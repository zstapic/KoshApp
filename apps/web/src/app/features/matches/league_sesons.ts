import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';


export interface LeagueSeason {
  id:number;
  id_league: number;
  id_season: number;
}


@Injectable({ providedIn: 'root' })
export class LeagueSeasons {
  private http = inject(HttpClient);

  getAll(): Observable<{ data: LeagueSeason[] }> {
    return this.http.get<{ data: LeagueSeason[] }>('/api/leagueSeason');
  }
}