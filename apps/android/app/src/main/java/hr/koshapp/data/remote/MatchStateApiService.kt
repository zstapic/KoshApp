package hr.koshapp.data.remote

import hr.koshapp.data.model.MatchEventRequest
import hr.koshapp.data.model.MatchEventResponse
import hr.koshapp.data.model.MatchStateResponse
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.POST
import retrofit2.http.Path

interface MatchStateApiService {

    @GET("api/matches/{id}/state")
    suspend fun getMatchState(@Path("id") id: Int): MatchStateResponse

    // Bez tijela zahtjeva: vrijeme završetka određuje poslužitelj.
    @POST("api/matches/{id}/finish")
    suspend fun finishMatch(@Path("id") id: Int): MatchEventResponse

    @POST("api/matches/{id}/events")
    suspend fun addEvent(
        @Path("id") id: Int,
        @Body body: MatchEventRequest
    ): MatchEventResponse

    @POST("api/matches/{id}/events/{eventId}/undo")
    suspend fun undoEvent(
        @Path("id") id: Int,
        @Path("eventId") eventId: String
    ): MatchEventResponse
}