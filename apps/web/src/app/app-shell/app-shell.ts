import { Component, inject } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { catchError, of } from 'rxjs';
import { Auth } from '../features/auth/auth';

@Component({
  imports: [RouterOutlet, RouterLink, RouterLinkActive],
  selector: 'app-app-shell',
  styleUrl: './app-shell.scss',
  templateUrl: './app-shell.html',
})
export class AppShell {
  private auth = inject(Auth);
  private router = inject(Router);

  onLogout(): void {
  this.auth.logout().pipe(
    catchError(() => of(null)),
  ).subscribe(() => {
    void this.router.navigateByUrl('/login', { replaceUrl: true });
  });
}
}
