import { Component, inject, OnInit, signal } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { RouterLink } from '@angular/router';
import { Coaches, Coach } from '../coaches';

@Component({
  selector: 'app-coach-list',
  imports: [RouterLink],
  templateUrl: './coach-list.html',
  styleUrl: './coach-list.scss',
})
export class CoachList implements OnInit {
  private coachesService = inject(Coaches);
  coaches = signal<Coach[]>([]);
  error = signal('');

  ngOnInit() {
    this.coachesService.getAll().subscribe(res => this.coaches.set(res.data));
  }

  remove(coach: Coach) {
    if (!confirm(`Obrisati trenera ${coach.first_name} ${coach.last_name}?`)) return;

    this.error.set('');
    this.coachesService.delete(coach.id).subscribe({
      next: () => this.coaches.update(list => list.filter(c => c.id !== coach.id)),
      error: (err: HttpErrorResponse) =>
        this.error.set(err.error?.message ?? 'Brisanje nije uspjelo.'),
    });
  }
}
