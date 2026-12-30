package hr.koshapp.data.model

import com.google.gson.annotations.SerializedName

data class MatchStateResponse(val data: MatchStateDto)

data class MatchStateDto(
    @SerializedName("match_id") val matchId: Int,
    val status: String?,
    @SerializedName("current_quarter") val currentQuarter: Int,
    @SerializedName("is_overtime") val isOvertime: Boolean,
    @SerializedName("quarter_open") val quarterOpen: Boolean,
    @SerializedName("can_finish") val canFinish: Boolean,
    val home: TeamStateDto,
    val away: TeamStateDto,
    // null ako ih poslužitelj ne pošalje
    @SerializedName("score_by_quarter") val scoreByQuarter: List<QuarterScoreDto>? = null,
    @SerializedName("running_score") val runningScore: List<RunningScoreDto>? = null,
    // zadnji neponišteni događaj (samo njega je moguće poništiti); null ako ga nema
    @SerializedName("last_event") val lastEvent: LastEventDto? = null
)

data class LastEventDto(
    val id: String,
    val type: String,                                 // npr. "score_2"
    val team: String?,
    @SerializedName("player_id") val playerId: Int?,
    @SerializedName("player_out_id") val playerOutId: Int?,
    val quarter: Int
)

// Bodovi postignuti u jednoj četvrtini (nisu kumulativni)
data class QuarterScoreDto(
    val quarter: Int,
    val home: Int,
    val away: Int,
    @SerializedName("is_finished") val isFinished: Boolean = false
)

// Jedan koš u tijeku rezultata, s ukupnim rezultatom nakon njega
data class RunningScoreDto(
    @SerializedName("event_id") val eventId: String?,
    val sequence: Int,
    val team: String?,                                // "home" ili "away"
    @SerializedName("player_id") val playerId: Int?,
    @SerializedName("jersey_number") val jerseyNumber: Int?,
    val points: Int,
    @SerializedName("home_score") val homeScore: Int,
    @SerializedName("away_score") val awayScore: Int,
    val quarter: Int
)

data class TeamStateDto(
    @SerializedName("club_team") val clubTeam: ClubTeamDto?,
    val score: Int,
    @SerializedName("team_fouls_current_quarter") val teamFoulsCurrentQuarter: Int,
    @SerializedName("in_bonus") val inBonus: Boolean,
    // ekipni faulovi po četvrtinama (1.-4., produžeci u 4.); null ako ih poslužitelj ne pošalje
    @SerializedName("team_fouls_by_quarter") val teamFoulsByQuarter: List<Int>? = null,
    val timeouts: List<TimeoutDto>,
    val hcc: List<HccDto>,
    val players: List<PlayerStateDto>,
    val coaches: List<CoachStateDto>
)

data class ClubTeamDto(val id: Int?, val name: String?)

data class TimeoutDto(val quarter: Int, val minute: Int?)

data class HccDto(val quarter: Int, val minute: Int?)

data class PlayerStateDto(
    @SerializedName("player_id") val playerId: Int,
    @SerializedName("jersey_number") val jerseyNumber: Int,
    @SerializedName("first_name") val firstName: String?,
    @SerializedName("last_name") val lastName: String?,
    val points: Int,
    @SerializedName("foul_count") val foulCount: Int,
    @SerializedName("on_court") val onCourt: Boolean,
    @SerializedName("is_disqualified") val isDisqualified: Boolean,
    // podaci za classic prikaz; null/false ako ih poslužitelj ne pošalje
    @SerializedName("license_number") val licenseNumber: String? = null,
    @SerializedName("is_captain") val isCaptain: Boolean = false,
    @SerializedName("is_starter") val isStarter: Boolean = false,
    @SerializedName("entered_game") val enteredGame: Boolean = false,
    val fouls: List<FoulDto>? = null
)

// Jedan faul igrača ili trenera: P, T, U, D (igrač) odnosno C, B, D (trener)
data class FoulDto(
    @SerializedName("event_id") val eventId: String? = null,
    val type: String,
    val quarter: Int
)

data class CoachStateDto(
    @SerializedName("coach_id") val coachId: Int,
    @SerializedName("first_name") val firstName: String?,
    @SerializedName("last_name") val lastName: String?,
    val role: String?,
    @SerializedName("is_disqualified") val isDisqualified: Boolean = false,
    @SerializedName("license_number") val licenseNumber: String? = null,
    val fouls: List<FoulDto>? = null
)