import { Component, inject, signal } from '@angular/core';
import { ActivatedRoute, Router } from '@angular/router';
import { FormsModule, NgForm } from '@angular/forms';
import { Auth, LoginRequest } from '../auth';
import { finalize } from 'rxjs';

@Component({
  imports: [FormsModule],
  selector: 'app-login',
  styleUrl: './login.scss',
  templateUrl: './login.html',
})
export class Login {
  private auth = inject(Auth);
  private router = inject(Router);
  private route = inject(ActivatedRoute);

  loginData: LoginRequest = {
        username: '',
        password: '',
        device_name: 'web',
        client: 'web'
    };
  message = signal("");
  submitting = signal(false);

  submit(form: NgForm): void {
    if (form.invalid || this.submitting()) {
      form.control.markAllAsTouched();
      return;
    }

    this.message.set('');
    this.submitting.set(true);

    this.auth.login(this.loginData).pipe(
      finalize(() => this.submitting.set(false))
    ).subscribe({
      next: () => {
        const returnUrl = this.route.snapshot.queryParamMap.get('returnUrl');
        const destination = returnUrl?.startsWith('/') && !returnUrl.startsWith('//')
            ? returnUrl : '/klubovi';
        void this.router.navigateByUrl(destination);
      },
      error: (error) => {
        this.message.set(error?.error?.message ?? 'Došlo je do greške. Pokušajte ponovno.');
        }      
      });
  }
}