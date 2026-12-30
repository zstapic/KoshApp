package hr.koshapp.ui.match

import hr.koshapp.data.model.CoachStateDto
import hr.koshapp.data.model.FoulDto
import hr.koshapp.data.model.MatchStateDto
import hr.koshapp.data.model.PlayerStateDto
import hr.koshapp.data.model.QuarterScoreDto
import hr.koshapp.data.model.RunningScoreDto
import hr.koshapp.data.model.TeamStateDto

fun MatchStateDto.toUi() = MatchUiState(
    homeTeam = home.toUi(),
    awayTeam = away.toUi(),
    quarter = currentQuarter,
    isOvertime = isOvertime,
    quarterOpen = quarterOpen,
    canFinish = canFinish,
    isFinished = status == "finished" || status == "submitted",
    quarterScores = scoreByQuarter.orEmpty().map { it.toUi() },
    baskets = runningScore.orEmpty().mapNotNull { it.toUi() },
    lastEvent = lastEvent?.let { event ->
        LastEventUi(
            id = event.id,
            type = event.type,
            playerNumber = (home.players + away.players).firstOrNull { it.playerId == event.playerId }?.jerseyNumber
        )
    }
)

private fun QuarterScoreDto.toUi() = QuarterScoreUi(
    quarter = quarter,
    home = home,
    away = away,
    isFinished = isFinished
)

// null ako ekipa nije poznata
private fun RunningScoreDto.toUi(): BasketUi? {
    val side = when (team) {
        "home" -> TeamSide.Home
        "away" -> TeamSide.Away
        else -> return null
    }
    return BasketUi(
        sequence = sequence,
        side = side,
        jerseyNumber = jerseyNumber,
        points = points,
        homeScore = homeScore,
        awayScore = awayScore,
        quarter = quarter
    )
}

private fun TeamStateDto.toUi() = TeamUi(
    name = clubTeam?.name ?: "",
    score = score,
    teamFoulsInQuarter = teamFoulsCurrentQuarter,
    teamFoulsByQuarter = List(4) { teamFoulsByQuarter?.getOrNull(it) ?: 0 },
    inBonus = inBonus,
    timeoutsUsedFirstHalf = timeouts.count { it.quarter in 1..2 },
    timeoutsUsedSecondHalf = timeouts.count { it.quarter in 3..4 },
    timeoutsUsedOvertime = timeouts.count { it.quarter > 4 },
    timeoutMinutesFirstHalf = timeouts.filter { it.quarter in 1..2 }.map { it.minute },
    timeoutMinutesSecondHalf = timeouts.filter { it.quarter in 3..4 }.map { it.minute },
    timeoutMinutesOvertime = timeouts.filter { it.quarter > 4 }.map { it.minute },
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
    disqualified = isDisqualified,
    licenseNumber = licenseNumber,
    isCaptain = isCaptain,
    isStarter = isStarter,
    enteredGame = enteredGame,
    foulList = fouls.orEmpty().map { it.toUi() }
)

private fun CoachStateDto.toUi() = CoachUi(
    id = coachId,
    role = if (role == "head") "HC" else "AC",
    name = "${firstName.orEmpty()} ${lastName.orEmpty()}".trim().ifEmpty { null },
    disqualified = isDisqualified,
    licenseNumber = licenseNumber,
    foulList = fouls.orEmpty().map { it.toUi() }
)

private fun FoulDto.toUi() = FoulUi(type = type, quarter = quarter)