import { Component, inject, OnInit, signal } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { RouterLink } from '@angular/router';
import { ClubTeams, ClubTeam } from '../club-teams';

@Component({
  selector: 'app-club-team-list',
  imports: [RouterLink],
  templateUrl: './club-team-list.html',
  styleUrl: './club-team-list.scss',
})
export class ClubTeamList implements OnInit {
  private clubTeamsService = inject(ClubTeams);

  clubTeams = signal<ClubTeam[]>([]);
  error = signal('');

  ngOnInit() {
    this.clubTeamsService.getAll().subscribe({
      next: res => this.clubTeams.set(res.data),
      error: () => this.error.set('Dohvat selekcija nije uspio.'),
    });
  }

  remove(clubTeam: ClubTeam) {
    if (!confirm(`Obrisati selekciju ${clubTeam.name}?`)) return;
    this.error.set('');
    this.clubTeamsService.delete(clubTeam.id).subscribe({
      next: () => this.clubTeams.update(list => list.filter(c => c.id !== clubTeam.id)),
      // 409 resource_in_use: poruka dolazi sa servera
      error: (err: HttpErrorResponse) =>
        this.error.set(err.error?.message ?? 'Brisanje nije uspjelo.'),
    });
  }
}