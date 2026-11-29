import { Routes } from '@angular/router';
import { ClubList } from './features/clubs/club-list/club-list';
import { ClubForm } from './features/clubs/club-form/club-form';
import { Login } from './features/auth/login/login';
import { AppShell } from './app-shell/app-shell';
import { authGuard, guestGuard } from './features/auth/auth-guard';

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
    ],
  },
  { path: '**', redirectTo: 'klubovi' },
];