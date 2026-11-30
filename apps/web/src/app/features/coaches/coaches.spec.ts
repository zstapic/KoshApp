import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Coaches } from './coaches';

describe('Coaches', () => {
  let service: Coaches;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    service = TestBed.inject(Coaches);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('dohvaća popis sa 100 zapisa po stranici', () => {
    service.getAll().subscribe();
    const req = http.expectOne(r => r.url === '/api/coaches');
    expect(req.request.method).toBe('GET');
    expect(req.request.params.get('per_page')).toBe('100');
    req.flush({ data: [], meta: { page: 1, per_page: 100, total: 0, last_page: 1 } });
  });

  it('šalje novog trenera', () => {
    const input = { first_name: 'Ivan', last_name: 'Kovačić', license_number: 'HKS-T-0193', club_id: 4 };
    service.create(input).subscribe();
    const req = http.expectOne('/api/coaches');
    expect(req.request.method).toBe('POST');
    expect(req.request.body).toEqual(input);
    req.flush({ data: { id: 7, ...input, club: { id: 4, name: 'KK Varaždin' } } });
  });

  it('mijenja i briše trenera po id-u', () => {
    const input = { first_name: 'Ivan', last_name: 'Novak', license_number: 'HKS-T-0193', club_id: 4 };
    service.update(7, input).subscribe();
    const put = http.expectOne('/api/coaches/7');
    expect(put.request.method).toBe('PUT');
    put.flush({ data: { id: 7, ...input, club: { id: 4, name: 'KK Varaždin' } } });

    service.delete(7).subscribe();
    const del = http.expectOne('/api/coaches/7');
    expect(del.request.method).toBe('DELETE');
    del.flush(null, { status: 204, statusText: 'No Content' });
  });
});
