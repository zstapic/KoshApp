package hr.koshapp.data.model

import com.google.gson.annotations.SerializedName

// Tijelo zahtjeva za POST api/matches/{id}/events
data class MatchEventRequest(
    val id: String,                                   // UUID koji generira klijent
    val type: String,                                 // npr. "score_2"
    val team: String?,                                // "home" ili "away"
    @SerializedName("player_id") val playerId: Int?,  // null za događaje bez igrača (timeout)
    val quarter: Int,
    val minute: Int? = null                           // minuta igre u četvrtini (timeout)
)

data class MatchEventResponse(val state: MatchStateDto)

data class ApiErrorBody(val message: String?, val code: String?)