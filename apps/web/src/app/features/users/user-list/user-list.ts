import { Component, inject, OnInit, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { HttpErrorResponse } from '@angular/common/http';
import { User, Users } from '../users';

@Component({
  imports: [RouterLink],
  selector: 'app-user-list',
  styleUrl: './user-list.scss',
  templateUrl: './user-list.html',
})
export class UserList {
  private userService=inject(Users);
  users=signal<User[]>([]);
  error=signal('');
      
    
  ngOnInit(){
    this.userService.getAll().subscribe(res=>this.users.set(res.data));
  }
    
  remove(user: User) {
    if (!confirm(`Obrisati korisnika ${user.username}, sa ulogom ${user.role}?`)) return;
    this.error.set('');
    this.userService.delete(user.id).subscribe({
      next: () => this.users.update(list => list.filter(r => r.id !== user.id)),
      error: (err: HttpErrorResponse) =>
        this.error.set(err.error?.message ?? 'Brisanje nije uspjelo.'),
      });
  }
}
