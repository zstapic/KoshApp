import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { CoachForm } from './coach-form';

describe('CoachForm', () => {
  let form: CoachForm;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [CoachForm],
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    form = TestBed.createComponent(CoachForm).componentInstance;
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('složi podatke za API iz polja forme', () => {
    form.firstName.set('Ivan');
    form.lastName.set('Kovačić');
    form.licenseNumber.set('HKS-T-0193');
    form.clubId.set(4);

    expect(form.buildInput()).toEqual({
      first_name: 'Ivan', last_name: 'Kovačić', license_number: 'HKS-T-0193', club_id: 4,
    });
  });

  it('prikazuje greške validacije iz 422 odgovora', () => {
    form.save();

    http.expectOne('/api/coaches').flush(
      { message: 'Greška', errors: { first_name: ['Ime je obavezno.'], club_id: ['Klub je obavezan.'] } },
      { status: 422, statusText: 'Unprocessable Content' },
    );

    expect(form.error()).toBe('Ime je obavezno. Klub je obavezan.');
  });
});
