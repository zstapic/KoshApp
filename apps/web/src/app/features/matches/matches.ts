import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';


export interface Match {
  id:number;
  match_number:number;
  round:number;
  id_league:number;
  id_host:number;
  id_guest:number;
  date:string;
  id_hall:number;
  id_referee:number;
  id_umpire1:number|null;
  id_umpire2:number|null;
  id_scribber:number;
  extra_scribber:string;
  time_keeper:string;
  operater_24s:string;
  status:string;
  start:string;
  id_start_token:number;
  finish:string;
  result_host:number;
  result_guest:number;
  protest:number;
  protest_footnote:string;
}

export interface MatchInput  {
  match_number:number;
  round:number;
  id_league:number;
  id_host:number;
  id_guest:number;
  date:string;
  id_hall:number;
  id_referee:number;
  id_umpire1:number | null;
  id_umpire2:number | null;
  id_scribber:number;
  extra_scribber:string;
  time_keeper:string;
  operater_24s:string;
}

@Injectable({ providedIn: 'root' })
export class Matches {
  private http = inject(HttpClient);

  getAll(): Observable<{ data: Match[] }> {
    return this.http.get<{ data: Match[] }>('/api/matches');
  }

  getOne(id: number): Observable<{ data: Match }> {
    return this.http.get<{ data: Match }>(`/api/matches/${id}`);
  }

  create(input: MatchInput): Observable<{ data: Match }> {
    return this.http.post<{ data: Match }>('/api/matches', input);
  }

  update(id: number, input: MatchInput): Observable<{ data: Match }> {
    return this.http.put<{ data: Match }>(`/api/matches/${id}`, input);
  }

  delete(id: number): Observable<void> {
    return this.http.delete<void>(`/api/matches/${id}`);
  }
}