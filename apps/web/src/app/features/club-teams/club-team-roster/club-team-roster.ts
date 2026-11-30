import { Component, computed, inject, OnInit, signal } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { FormsModule } from '@angular/forms';
import { ClubTeams, ClubTeam } from '../club-teams';
import { Rosters, RosterPlayer } from '../rosters';

@Component({
  selector: 'app-club-team-roster',
  imports: [FormsModule, RouterLink],
  templateUrl: './club-team-roster.html',
  styleUrl: './club-team-roster.scss',
})
export class ClubTeamRoster implements OnInit {
  private route = inject(ActivatedRoute);
  private clubTeamsService = inject(ClubTeams);
  private rostersService = inject(Rosters);

  private clubTeamId = Number(this.route.snapshot.paramMap.get('id'));

  clubTeam = signal<ClubTeam | null>(null);
  roster = signal<RosterPlayer[]>([]);
  allPlayers = signal<RosterPlayer[]>([]);
  selectedPlayerId = signal<number | null>(null);
  error = signal('');

  // igrači iz istog kluba koji još nisu u kadru (to nudimo u padajućem popisu)
  available = computed(() => {
    const team = this.clubTeam();
    if (!team) return [];
    const inRosterIds = this.roster().map(p => p.id);
    return this.allPlayers().filter(
      p => p.club.id === team.club.id && !inRosterIds.includes(p.id),
    );
  });

  ngOnInit() {
    this.clubTeamsService.getOne(this.clubTeamId).subscribe({
      next: res => this.clubTeam.set(res.data),
      error: () => this.error.set('Selekcija nije pronađena.'),
    });
    this.rostersService.getRoster(this.clubTeamId).subscribe({
      next: res => this.roster.set(res.data),
      error: () => this.error.set('Dohvat kadra nije uspio.'),
    });
    this.rostersService.getAllPlayers().subscribe({
      next: res => this.allPlayers.set(res.data),
      error: () => this.error.set('Dohvat igrača nije uspio.'),
    });
  }

  add() {
    const playerId = this.selectedPlayerId();
    if (playerId === null) return;
    this.error.set('');
    this.rostersService.add(this.clubTeamId, playerId).subscribe({
      next: res => {
        this.roster.update(list => [...list, res.data]);
        this.selectedPlayerId.set(null);
      },
      // 422: poruka za polje player_id (prestar, premlad, drugi klub...)
      error: (err: HttpErrorResponse) =>
        this.error.set(
          err.error?.errors?.player_id?.[0] ?? err.error?.message ?? 'Dodavanje nije uspjelo.',
        ),
    });
  }

  remove(player: RosterPlayer) {
    if (!confirm(`Ukloniti ${player.first_name} ${player.last_name} iz kadra?`)) return;
    this.error.set('');
    this.rostersService.remove(this.clubTeamId, player.id).subscribe({
      next: () => this.roster.update(list => list.filter(p => p.id !== player.id)),
      // 409 resource_in_use: igrač je u sastavu neke utakmice
      error: (err: HttpErrorResponse) =>
        this.error.set(err.error?.message ?? 'Uklanjanje nije uspjelo.'),
    });
  }
}