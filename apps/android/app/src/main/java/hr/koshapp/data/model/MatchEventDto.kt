package hr.koshapp.data.model

import com.google.gson.annotations.SerializedName

// Tijelo zahtjeva za POST api/matches/{id}/events
data class MatchEventRequest(
    val id: String,                                   // UUID koji generira klijent
    val type: String,                                 // npr. "score_2"
    val team: String?,                                // "home" ili "away"
    @SerializedName("player_id") val playerId: Int?,  // igrač (koš) ili igrač koji ulazi (zamjena); null za timeout
    val quarter: Int,
    val minute: Int? = null,                          // minuta igre u četvrtini (timeout, HCC)
    @SerializedName("player_out_id") val playerOutId: Int? = null, // igrač koji izlazi (zamjena)
    @SerializedName("coach_id") val coachId: Int? = null,             // glavni trener (HCC, faulovi trenera i klupe)
    @SerializedName("assistant_coach_id") val assistantCoachId: Int? = null // isključeni pomoćni trener (B uz diskvalifikaciju)
)

data class MatchEventResponse(val state: MatchStateDto)

data class ApiErrorBody(val message: String?, val code: String?)