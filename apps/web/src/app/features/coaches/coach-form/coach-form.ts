import { Component, inject, OnInit, signal } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { Coaches, CoachInput } from '../coaches';
import { Clubs, Club } from '../../clubs/clubs';

@Component({
  selector: 'app-coach-form',
  imports: [FormsModule, RouterLink],
  templateUrl: './coach-form.html',
  styleUrl: './coach-form.scss',
})
export class CoachForm implements OnInit {
  private coachesService = inject(Coaches);
  private clubsService = inject(Clubs);
  private router = inject(Router);
  private route = inject(ActivatedRoute);

  id: number | null = null;          // null = novi trener
  firstName = signal('');
  lastName = signal('');
  licenseNumber = signal('');
  clubId = signal<number | null>(null);
  clubs = signal<Club[]>([]);
  error = signal('');

  ngOnInit() {
    this.clubsService.getAll().subscribe(res => this.clubs.set(res.data));

    const idParam = this.route.snapshot.paramMap.get('id');
    if (idParam) {
      this.id = Number(idParam);
      this.coachesService.getOne(this.id).subscribe({
        next: res => {
          const c = res.data;
          this.firstName.set(c.first_name);
          this.lastName.set(c.last_name);
          this.licenseNumber.set(c.license_number);
          this.clubId.set(c.club.id);
        },
        error: () => this.error.set('Trener nije pronađen.'),
      });
    }
  }

  buildInput(): CoachInput {
    return {
      first_name: this.firstName(),
      last_name: this.lastName(),
      license_number: this.licenseNumber(),
      club_id: this.clubId(),
    };
  }

  save() {
    this.error.set('');
    const input = this.buildInput();

    const request = this.id === null
      ? this.coachesService.create(input)
      : this.coachesService.update(this.id, input);

    request.subscribe({
      next: () => this.router.navigate(['/treneri']),
      error: (err: HttpErrorResponse) => {
        const errors = err.error?.errors;
        this.error.set(
          errors ? Object.values(errors).flat().join(' ') : (err.error?.message ?? 'Spremanje nije uspjelo.')
        );
      },
    });
  }
}
