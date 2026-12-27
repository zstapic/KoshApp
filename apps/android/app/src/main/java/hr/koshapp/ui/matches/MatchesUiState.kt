package hr.koshapp.ui.matches

import hr.koshapp.data.model.Utakmica
import java.time.LocalDateTime
import java.time.format.DateTimeFormatter

data class MatchUi(
    val id: Int,
    val hall: String,
    val homeTeam: String,
    val awayTeam: String,
    val centerText: String,
    val date: String
)

data class MatchesTabState(
    val isLoading: Boolean = true,
    val matches: List<MatchUi> = emptyList(),
    val error: String? = null
)

data class MatchesUiState(
    val upcoming: MatchesTabState = MatchesTabState(),
    val played: MatchesTabState = MatchesTabState()
)

private val dbFormat = DateTimeFormatter.ofPattern("yyyy-MM-dd HH:mm:ss")
private val timeFormat = DateTimeFormatter.ofPattern("HH:mm")
private val dateFormat = DateTimeFormatter.ofPattern("dd.MM.yyyy.")

private fun String.toDateTimeOrNull(): LocalDateTime? =
    runCatching { LocalDateTime.parse(this, dbFormat) }.getOrNull()
fun Utakmica.toUpcomingUi(): MatchUi {
    val dt = datumVrijeme?.toDateTimeOrNull()
    return MatchUi(
        id = id,
        hall = dvorana?.naziv ?: "",
        homeTeam = selekcijaDomacin?.klub?.naziv ?: "",
        awayTeam = selekcijaGost?.klub?.naziv ?: "",
        centerText = dt?.format(timeFormat) ?: "-",
        date = dt?.format(dateFormat) ?: ""
    )
}

fun Utakmica.toPlayedUi(): MatchUi {
    val dt = datumVrijeme?.toDateTimeOrNull()
    return MatchUi(
        id = id,
        hall = dvorana?.naziv ?: "",
        homeTeam = selekcijaDomacin?.klub?.naziv ?: "",
        awayTeam = selekcijaGost?.klub?.naziv ?: "",
        centerText = "${rezultatDomacin ?: "x"} - ${rezultatGost ?: "x"}",
        date = dt?.format(dateFormat) ?: ""
    )
}