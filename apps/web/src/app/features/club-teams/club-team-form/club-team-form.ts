import { Component, inject, OnInit, signal } from '@angular/core';
import { HttpErrorResponse } from '@angular/common/http';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { ClubTeams, ClubTeamInput } from '../club-teams';
import { Clubs } from '../../clubs/clubs';
import { Categories, Category } from '../../categories/categories';

@Component({
  selector: 'app-club-team-form',
  imports: [FormsModule, RouterLink],
  templateUrl: './club-team-form.html',
  styleUrl: './club-team-form.scss',
})
export class ClubTeamForm implements OnInit {
  private clubTeamsService = inject(ClubTeams);
  private clubsService = inject(Clubs);
  private categoriesService = inject(Categories);
  private router = inject(Router);
  private route = inject(ActivatedRoute);

  id: number | null = null;   // null = nova selekcija, broj = uređivanje

  name = signal('');
  clubId = signal<number | null>(null);
  categoryId = signal<number | null>(null);

  clubs = signal<{ id: number; name: string }[]>([]);   // za padajući izbornik
  categories = signal<Category[]>([]);                  // za padajući izbornik

  error = signal('');
  saving = signal(false);

  private lastSuggestion = '';   // zadnji naziv koji je aplikacija sama predložila

  ngOnInit() {
    // popisi za padajuće izbornike
    this.clubsService.getAll().subscribe(res => this.clubs.set(res.data));
    this.categoriesService.getAll().subscribe(res => this.categories.set(res.data));

    // ako u adresi postoji :id, uređujemo postojeću selekciju
    const idParam = this.route.snapshot.paramMap.get('id');
    if (idParam) {
      this.id = Number(idParam);
      this.clubTeamsService.getOne(this.id).subscribe({
        next: res => {
          this.name.set(res.data.name);
          this.clubId.set(res.data.club.id);
          this.categoryId.set(res.data.category.id);
        },
        error: () => this.error.set('Selekcija nije pronađena.'),
      });
    }
  }

  onClubChange(id: number | null) {
    this.clubId.set(id);
    this.suggestName();
  }

  onCategoryChange(id: number | null) {
    this.categoryId.set(id);
    this.suggestName();
  }

  // Predloži naziv "Klub Kategorija", ali samo ako je polje prazno
  // ili još ima naš prethodni prijedlog (admin ga nije sam mijenjao).
  private suggestName() {
    const club = this.clubs().find(c => c.id === this.clubId());
    const category = this.categories().find(c => c.id === this.categoryId());
    if (!club || !category) return;

    const name = this.name().trim();
    if (name === '' || name === this.lastSuggestion) {
      this.lastSuggestion = `${club.name} ${category.name}`;
      this.name.set(this.lastSuggestion);
    }
  }

  save() {
    this.error.set('');

    if (!this.name().trim() || this.clubId() === null || this.categoryId() === null) {
      this.error.set('Upiši naziv te odaberi klub i kategoriju.');
      return;
    }

    const input: ClubTeamInput = {
      name: this.name(),
      club_id: this.clubId(),
      category_id: this.categoryId(),
    };

    const request = this.id === null
      ? this.clubTeamsService.create(input)
      : this.clubTeamsService.update(this.id, input);

    this.saving.set(true);
    request.subscribe({
      next: () => this.router.navigate(['/selekcije']),
      error: (err: HttpErrorResponse) => {
        this.saving.set(false);
        const errors = err.error?.errors;
        if (err.status === 422 && errors) {
          this.error.set(Object.values(errors).flat().join(' '));
        } else {
          this.error.set(err.error?.message ?? 'Spremanje nije uspjelo.');
        }
      },
    });
  }
}