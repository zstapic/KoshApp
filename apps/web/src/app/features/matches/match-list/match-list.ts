import { Component, inject, OnInit, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Matches, Match } from '../matches';
import { HttpErrorResponse } from '@angular/common/http';
import { ClubTeams } from '../../club-teams/club-teams';
import { Halls } from '../../halls/halls';
import { Users } from '../../users/users';
import { Referees } from '../../referee/referees';

@Component({
  selector: 'app-match-list',
  imports: [RouterLink],
  templateUrl: './match-list.html',
  styleUrl: './match-list.scss',
})
export class MatchList implements OnInit {
  private matchService = inject(Matches);
  matches = signal<Match[]>([]);

  private teamsSvc = inject(ClubTeams);
  teamNames = signal(new Map<number, string>());

  private hallssSvc = inject(Halls);
  hallNames = signal(new Map<number, string>());

  private refereesSvc = inject(Referees);
  refereeNames = signal(new Map<number, string>());

  private usersSvc = inject(Users);
  userNames = signal(new Map<number, string>());

  ngOnInit() {
    this.matchService.getAll().subscribe(res => this.matches.set(res.data));
    this.teamsSvc.getAll().subscribe(r =>this.teamNames.set(new Map(r.data.map(t => [t.id, t.name]))));
    this.hallssSvc.getAll().subscribe(r =>this.hallNames.set(new Map(r.data.map(t => [t.id, t.name]))));
    this.refereesSvc.getAll().subscribe(r =>this.refereeNames.set(new Map(r.data.map(t => [t.id, `${t.first_name} ${t.last_name}`]))));
    this.usersSvc.getAll().subscribe(r =>this.userNames.set(new Map(r.data.map(t => [t.id, t.username]))));
  }

  error = signal('');

  remove(match: Match) {
    if (!confirm('Obrisati utakmicu ' + match.match_number + '?')) return;
    this.error.set('');
    this.matchService.delete(match.id).subscribe({
      next: () => this.matches.update(list => list.filter(c => c.id !== match.id)),
      error: (err: HttpErrorResponse) =>
        this.error.set(err.error?.message ?? 'Brisanje nije uspjelo.'),
    });
  }

  refereeName(id: number | null | undefined): string {
    return id == null ? '' : (this.refereeNames().get(id) ?? '');
  }
}