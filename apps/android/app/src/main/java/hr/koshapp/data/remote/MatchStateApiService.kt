package hr.koshapp.data.remote

import hr.koshapp.data.model.MatchStateResponse
import retrofit2.http.GET
import retrofit2.http.Path

interface MatchStateApiService {

    @GET("api/matches/{id}/state")
    suspend fun getMatchState(@Path("id") id: Int): MatchStateResponse
}