import { Component, inject, OnInit, signal } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { Matches } from '../matches';
import { User, Users } from '../../users/users';
import { Referees, Referee } from '../../referee/referees';
import { ClubTeams, ClubTeam } from '../../club-teams/club-teams';
import { Hall, Halls } from '../../halls/halls';
import { LeagueSeasons, LeagueSeason } from '../league_sesons';



@Component({
  imports: [FormsModule,RouterLink],
  selector: 'app-match-form',
  styleUrl: './match-form.scss',
  templateUrl: './match-form.html',
})
export class MatchForm implements OnInit{
  private leagueSeasonService=inject(LeagueSeasons);
  private matchService = inject(Matches);
  private scriberService = inject(Users);
  private refereeService = inject(Referees);
  private clubTeamsService = inject(ClubTeams);
  private hallService = inject(Halls);
  private router = inject(Router);
  private route = inject(ActivatedRoute);

  id: number | null = null;          // null = novi igrač
  round= signal<number>(1);
  number= signal<number>(1);
  leagueId = signal<number>(0);
  leagues = signal<LeagueSeason[]>([]);
  date= signal('');
  extraScribber= signal(' ');
  timeKeeper= signal(' ');
  operater24s= signal(' ');
  scribberId = signal<number>(0);
  scribbers = signal<User[]>([]);
  refereeId = signal<number>(0);
  refereeId1 = signal<number | null>(null);
  refereeId2 = signal<number | null>(null);
  referees = signal<Referee[]>([]);
  clubTeamDId = signal<number>(0);
  clubTeamGId = signal<number>(0);
  clubTeams = signal<ClubTeam[]>([]);
  hallId = signal<number>(0);
  halls = signal<Hall[]>([]);
  
  error = signal('');
  minRoundError=signal('');

  ngOnInit() {
    this.scriberService.getAllByRole("Zapisnicar").subscribe(res => this.scribbers.set(res.data));
    this.refereeService.getAll().subscribe(res => this.referees.set(res.data));
    this.clubTeamsService.getAll().subscribe(res => this.clubTeams.set(res.data));
    this.hallService.getAll().subscribe(res => this.halls.set(res.data));
    this.leagueSeasonService.getAll().subscribe(res => this.leagues.set(res.data));

    const idParam = this.route.snapshot.paramMap.get('id');
    if (idParam) {
      this.id = Number(idParam);
      this.matchService.getOne(this.id).subscribe({
        next: res => {
          const p = res.data;
          this.number.set(p.match_number);
          this.round.set(p.round);
          this.leagueId.set(p.id_league);
          this.clubTeamDId.set(p.id_host);
          this.clubTeamGId.set(p.id_guest);
          this.date.set(p.date);
          this.hallId.set(p.id_hall)
          this.refereeId.set(p.id_referee);
          this.refereeId1.set(p.id_umpire1);
          this.refereeId2.set(p.id_umpire2);
          this.scribberId.set(p.id_scribber);
          this.extraScribber.set(p.extra_scribber);
          this.timeKeeper.set(p.time_keeper);
          this.operater24s.set(p.operater_24s);
        },
        error: () => this.error.set('Utakmica nije pronađena.'),
      });
    }
  }

  save() {
    if (this.leagueId()===0 || this.clubTeamDId() === 0 || this.clubTeamGId() === 0 || this.hallId() === 0 || this.refereeId() === 0 || this.scribberId() === 0) {
      this.error.set('Odaberi ligu, selekciju domaćina, selekciju gosta, dvoranu, glavnog suca i zapisničara.');
      return;
    }
    this.error.set('');
    const input = {
      match_number:this.number(),
      round: this.round(),
      id_league:this.leagueId(),
      id_host: this.clubTeamDId(),
      id_guest: this.clubTeamGId(),
      date: this.date(),
      id_hall: this.hallId(),
      id_referee: this.refereeId(),
      id_umpire1: this.refereeId1(),
      id_umpire2: this.refereeId2(),
      id_scribber: this.scribberId(),
      extra_scribber: this.extraScribber(),
      time_keeper: this.timeKeeper(),
      operater_24s: this.operater24s(),
    };

    const request = this.id === null
      ? this.matchService.create(input)
      : this.matchService.update(this.id, input);

    request.subscribe({
      next: () => this.router.navigate(['/utakmice']),
      error: (err: HttpErrorResponse) => {
        const errors = err.error?.errors;
        this.error.set(
          errors ? Object.values(errors).flat().join(' ') : (err.error?.message ?? 'Spremanje nije uspjelo.')
        );
      },
    });
  }
}
