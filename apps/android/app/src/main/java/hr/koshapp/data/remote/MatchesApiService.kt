package hr.koshapp.data.remote

import hr.koshapp.data.model.Utakmica
import retrofit2.http.GET

interface MatchesApiService {

    @GET("api/matches/played")
    suspend fun getOdigrane(): List<Utakmica>

    @GET("api/matches/upcoming")
    suspend fun getNadolazece(): List<Utakmica>
}