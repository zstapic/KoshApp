import { HttpInterceptorFn, HttpErrorResponse } from '@angular/common/http';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { Auth } from './auth';
import { inject } from '@angular/core';

export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const auth = inject(Auth);
  const router = inject(Router);

 const isApiRequest = req.url.startsWith('/api/');
  const token = auth.getToken();

  const authReq =
    isApiRequest && token
      ? req.clone({
          setHeaders: { Authorization: `Bearer ${token}` },
        })
      : req;

  const requestPath = req.url.split('?')[0];
  const isLoginRequest = requestPath === '/api/auth/login';
  const isStatusRequest = requestPath === '/api/auth/me';

  return next(authReq).pipe(
    catchError((error: unknown) => {
      if (
        isApiRequest &&
        !isLoginRequest &&
        !isStatusRequest &&
        error instanceof HttpErrorResponse &&
        error.status === 401
      ) {
        auth.clearToken();

        const currentPath = router.url.split('?')[0];
        if (currentPath !== '/login') {
          void router.navigate(['/login'], {
            queryParams: { returnUrl: router.url },
            replaceUrl: true,
          });
        }
      }

      return throwError(() => error);
    }),
  );
};