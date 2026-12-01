import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink, Router, ActivatedRoute } from '@angular/router';
import { HttpErrorResponse } from '@angular/common/http';
import { Users } from '../users';

@Component({
  imports: [FormsModule, RouterLink],
  selector: 'app-user-form',
  styleUrl: './user-form.scss',
  templateUrl: './user-form.html',
})
export class UserForm {
  private userService = inject(Users);
  private router = inject(Router);
  private route = inject(ActivatedRoute);
    
  id: number | null = null;   
  username = signal('');
  role = signal('');
  active = signal(true);
  password = signal('');
  error = signal('');
    
      ngOnInit() {
        const idParam = this.route.snapshot.paramMap.get('id');
        if (idParam) {
          this.id = Number(idParam);
          this.userService.getOne(this.id).subscribe({
            next: res => {
              const p = res.data;
              this.username.set(p.username);
              this.role.set(p.role);
              this.active.set(!!p.active);
            },
            error: () => this.error.set('Korisnik nije pronađen.'),
          });
        }
      }
    
      save() {
        //console.log(this.active());
        this.error.set('');
        const input: {
          username: string;
          role: string | null;
          active: number;
          password?: string;
        } = {
          username: this.username(),
          role: this.role(),
          active: this.active() ? 1 : 0,
        };

        // lozinku šalji samo ako je upisana (pri uređivanju prazno = bez promjene)
        if (this.password()) {
          input.password = this.password();
        }
    
        const request = this.id === null
          ? this.userService.create(input)
          : this.userService.update(this.id, input);
    
        request.subscribe({
          next: () => this.router.navigate(['/korisnici']),
          error: (err: HttpErrorResponse) =>
            this.error.set(err.error?.errors?.name?.[0] ?? err.error?.message ?? 'Spremanje nije uspjelo.'),
        });
      }
}
