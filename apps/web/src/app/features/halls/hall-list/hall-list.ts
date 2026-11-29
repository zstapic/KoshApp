import { Component, inject, OnInit, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { HttpErrorResponse } from '@angular/common/http';
import { Hall, Halls } from '../halls';

@Component({
  imports: [RouterLink],
  selector: 'app-hall-list',
  styleUrl: './hall-list.scss',
  templateUrl: './hall-list.html',
})
export class HallList {
  private hallService=inject(Halls);
    halls=signal<Hall[]>([]);
    error=signal('');
    
  
    ngOnInit(){
      this.hallService.getAll().subscribe(res=>this.halls.set(res.data));
    }
  
    remove(hall: Hall) {
        if (!confirm(`Obrisati dvoranu ${hall.name}, u mjestu ${hall.location}?`)) return;
        this.error.set('');
        this.hallService.delete(hall.id).subscribe({
          next: () => this.halls.update(list => list.filter(r => r.id !== hall.id)),
          error: (err: HttpErrorResponse) =>
            this.error.set(err.error?.message ?? 'Brisanje nije uspjelo.'),
        });
      }
}
