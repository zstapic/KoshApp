package hr.koshapp.ui.match

import hr.koshapp.data.model.CoachStateDto
import hr.koshapp.data.model.MatchStateDto
import hr.koshapp.data.model.PlayerStateDto
import hr.koshapp.data.model.TeamStateDto

fun MatchStateDto.toUi() = MatchUiState(
    homeTeam = home.toUi(),
    awayTeam = away.toUi(),
    quarter = currentQuarter,
    isOvertime = isOvertime
)

private fun TeamStateDto.toUi() = TeamUi(
    name = clubTeam?.name ?: "",
    score = score,
    teamFoulsInQuarter = teamFoulsCurrentQuarter,
    inBonus = inBonus,
    timeoutsUsedFirstHalf = timeouts.count { it.quarter in 1..2 },
    timeoutsUsedSecondHalf = timeouts.count { it.quarter in 3..4 },
    timeoutsUsedOvertime = timeouts.count { it.quarter > 4 },
    hccUsed = hcc.map { if (it.minute != null) "Q${it.quarter} ${it.minute}" else "Q${it.quarter}" },
    coaches = coaches.map { it.toUi() },
    players = players.map { it.toUi() }
)

private fun PlayerStateDto.toUi() = PlayerUi(
    id = playerId,
    number = jerseyNumber,
    name = "${firstName.orEmpty()} ${lastName.orEmpty()}".trim(),
    points = points,
    fouls = foulCount,
    onCourt = onCourt,
    disqualified = isDisqualified
)

private fun CoachStateDto.toUi() = CoachUi(
    role = if (role == "head") "HC" else "AC",
    name = "${firstName.orEmpty()} ${lastName.orEmpty()}".trim().ifEmpty { null }
)