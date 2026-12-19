package hr.koshapp.data.model

import com.google.gson.annotations.SerializedName

data class MatchStateResponse(val data: MatchStateDto)

data class MatchStateDto(
    @SerializedName("match_id") val matchId: Int,
    val status: String?,
    @SerializedName("current_quarter") val currentQuarter: Int,
    @SerializedName("is_overtime") val isOvertime: Boolean,
    val home: TeamStateDto,
    val away: TeamStateDto
)

data class TeamStateDto(
    @SerializedName("club_team") val clubTeam: ClubTeamDto?,
    val score: Int,
    @SerializedName("team_fouls_current_quarter") val teamFoulsCurrentQuarter: Int,
    @SerializedName("in_bonus") val inBonus: Boolean,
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
    @SerializedName("is_disqualified") val isDisqualified: Boolean
)

data class CoachStateDto(
    @SerializedName("first_name") val firstName: String?,
    @SerializedName("last_name") val lastName: String?,
    val role: String?
)