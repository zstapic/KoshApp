import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { catchError, map, of } from 'rxjs';
import { Auth } from './auth';

export const authGuard: CanActivateFn = (_route, state) => {
  const auth = inject(Auth);
  const router = inject(Router);

  if (!auth.getToken()) {
    return router.createUrlTree(['/login'], {
      queryParams: { returnUrl: state.url },
    });
  }

  // A token exists, but ask the backend whether it's still valid.
  return auth.checkStatus().pipe(
    map(() => true as const),
    catchError(() => {
      auth.clearToken();

      return of(
        router.createUrlTree(['/login'], {
          queryParams: { returnUrl: state.url },
        }),
      );
    }),
  );
};

export const guestGuard: CanActivateFn = () => {
  const auth = inject(Auth);
  const router = inject(Router);

  if (!auth.getToken()) {
    return true;
  }

  // Don't show login to someone whose token is still valid.
  return auth.checkStatus().pipe(
    map(() => router.createUrlTree(['/klubovi'])),
    catchError(() => {
      auth.clearToken();
      return of(true);
    }),
  );
};