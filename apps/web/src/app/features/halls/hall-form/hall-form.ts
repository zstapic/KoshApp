import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink, Router, ActivatedRoute } from '@angular/router';
import { HttpErrorResponse } from '@angular/common/http';
import { Halls } from '../halls';

@Component({
  imports: [FormsModule, RouterLink],
  selector: 'app-hall-form',
  styleUrl: './hall-form.scss',
  templateUrl: './hall-form.html',
})
export class HallForm {
  private hallService = inject(Halls);
    private router = inject(Router);
    private route = inject(ActivatedRoute);
  
    id: number | null = null;          // null = nova dvorana
    name = signal('');
    location = signal('');
    error = signal('');
  
    ngOnInit() {
      const idParam = this.route.snapshot.paramMap.get('id');
      if (idParam) {
        this.id = Number(idParam);
        this.hallService.getOne(this.id).subscribe({
          next: res => {
            const p = res.data;
            this.name.set(p.name);
            this.location.set(p.location);
          },
          error: () => this.error.set('Dvorana nije pronađena.'),
        });
      }
    }
  
    save() {
      this.error.set('');
      const input = {
        name: this.name(),
        location: this.location(),
      };
  
      const request = this.id === null
        ? this.hallService.create(input)
        : this.hallService.update(this.id, input);
  
      request.subscribe({
        next: () => this.router.navigate(['/dvorane']),
        error: (err: HttpErrorResponse) =>
          this.error.set(err.error?.errors?.name?.[0] ?? err.error?.message ?? 'Spremanje nije uspjelo.'),
      });
    }
}
