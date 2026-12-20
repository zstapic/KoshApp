import { Component, inject, OnInit, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { Matches, Match } from '../matches';
import { HttpErrorResponse } from '@angular/common/http';

@Component({
  selector: 'app-match-list',
  imports: [RouterLink],
  templateUrl: './match-list.html',
  styleUrl: './match-list.scss',
})
export class MatchList implements OnInit {
  private matchService = inject(Matches);
  matches = signal<Match[]>([]);

  ngOnInit() {
    this.matchService.getAll().subscribe(res => this.matches.set(res.data));
  }

  error = signal('');

  remove(match: Match) {
    if (!confirm('Obrisati utakmicu ' + match.match_number + '?')) return;
    this.error.set('');
    this.matchService.delete(match.id).subscribe({
      next: () => this.matches.update(list => list.filter(c => c.id !== match.id)),
      error: (err: HttpErrorResponse) =>
        this.error.set(err.error?.message ?? 'Brisanje nije uspjelo.'),
    });
  }


}