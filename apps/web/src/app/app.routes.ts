import { Routes } from '@angular/router';
import { ClubList } from './features/clubs/club-list/club-list';
import { ClubForm } from './features/clubs/club-form/club-form';
import { CategoryList } from './features/categories/category-list/category-list';
import { CategoryForm } from './features/categories/category-form/category-form';
import { PlayerList } from './features/players/player-list/player-list';
import { PlayerForm } from './features/players/player-form/player-form';
import { CoachList } from './features/coaches/coach-list/coach-list';
import { CoachForm } from './features/coaches/coach-form/coach-form';
import { RefereeList } from './features/referee/referee-list/referee-list';
import { RefereeForm } from './features/referee/referee-form/referee-form';
import { ClubTeamList } from './features/club-teams/club-team-list/club-team-list';
import { ClubTeamForm } from './features/club-teams/club-team-form/club-team-form';
import { HallList } from './features/halls/hall-list/hall-list';
import { HallForm } from './features/halls/hall-form/hall-form';
import { ClubTeamRoster } from './features/club-teams/club-team-roster/club-team-roster';
import { Login } from './features/auth/login/login';
import { AppShell } from './app-shell/app-shell';
import { authGuard, guestGuard } from './features/auth/auth-guard';
import { UserList } from './features/users/user-list/user-list';
import { UserForm } from './features/users/user-form/user-form';
import { MatchList } from './features/matches/match-list/match-list';
import { MatchForm } from './features/matches/match-form/match-form';

export const routes: Routes = [
  {
    path: 'login',
    component: Login,
    canActivate: [guestGuard],
  },
  {
    path: '',
    component: AppShell,
    canActivateChild: [authGuard],
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'klubovi' },
      { path: 'klubovi', component: ClubList },
      { path: 'klubovi/novi', component: ClubForm },
      { path: 'klubovi/:id/uredi', component: ClubForm },
      { path: 'kategorije', component: CategoryList },
      { path: 'kategorije/novi', component: CategoryForm },
      { path: 'kategorije/:id/uredi', component: CategoryForm },
      { path: 'igraci', component: PlayerList },
      { path: 'igraci/novi', component: PlayerForm },
      { path: 'igraci/:id/uredi', component: PlayerForm },
      { path: 'treneri', component: CoachList },
      { path: 'treneri/novi', component: CoachForm },
      { path: 'treneri/:id/uredi', component: CoachForm },
      { path: 'suci', component: RefereeList },
      { path: 'suci/novi', component: RefereeForm },
      { path: 'suci/:id/uredi', component: RefereeForm },
      { path: 'selekcije', component: ClubTeamList },
      { path: 'selekcije/novi', component: ClubTeamForm },
      { path: 'selekcije/:id/uredi', component: ClubTeamForm },
      { path: 'dvorane', component: HallList },
      { path: 'dvorane/novi', component: HallForm },
      { path: 'dvorane/:id/uredi', component: HallForm },
      { path: 'selekcije/:id/kadar', component: ClubTeamRoster },
      { path: 'korisnici', component: UserList },
      { path: 'korisnici/novi', component: UserForm },
      { path: 'korisnici/:id/uredi', component: UserForm },
      { path: 'utakmice', component: MatchList },
      { path: 'utakmice/novi', component: MatchForm },
      { path: 'utakmice/:id/uredi', component: MatchForm },
      { path: 'login', component: Login },
    ],
  },
    { path: '**', redirectTo: 'klubovi' },
];