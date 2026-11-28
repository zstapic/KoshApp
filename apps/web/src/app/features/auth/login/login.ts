
import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Auth, LoginRequest } from '../auth';

@Component({
  imports: [FormsModule],
  selector: 'app-login',
  styleUrl: './login.scss',
  templateUrl: './login.html',
})
export class Login {
 private auth = inject(Auth);

  loginData: LoginRequest = {
        username: '',
        password: '',
        device_name: 'web',
        client: 'web'
    };
  message = signal("");

  submit(): void {
    this.auth.login(this.loginData).subscribe({
      next: () => {
        this.message.set('Login request succeeded.');
        
      },
      error: () => {
        this.message.set('Login failed');
      },
    });
  }

  checkStatus(): void{
    this.auth.checkStatus().subscribe({
    next: () => {
      this.message.set('A user is logged in.');
    },
    error: () => {
      this.message.set("User is not logged in");
    },
  });
  }

  logout(): void{
    this.auth.logout().subscribe({
      next: () => {
        this.message.set('Logged out successfully.');
      },
      error: () => {
        this.message.set('Logout failed.');
      },
    });
  }
}