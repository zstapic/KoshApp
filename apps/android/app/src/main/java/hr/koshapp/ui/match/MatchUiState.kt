package hr.koshapp.ui.match

data class MatchUiState(
    val homeTeam: TeamUi,
    val awayTeam: TeamUi,
    val quarter: Int,
    val isOvertime: Boolean = false,
    val quarterOpen: Boolean = true,   // false nakon kraja četvrtine, dok sljedeća ne počne
    val canFinish: Boolean = false,    // nakon 4. četvrtine / produžetka, rezultat nije izjednačen
    val isFinished: Boolean = false,   // utakmica je završena, nema novih događaja
    val quarterScores: List<QuarterScoreUi> = emptyList(),
    val baskets: List<BasketUi> = emptyList(),   // tijek rezultata
    val lastEvent: LastEventUi? = null           // zadnji neponišteni događaj, samo njega je moguće poništiti
)

// Zadnji događaj za gumb "Poništi": vrsta i broj dresa igrača (ako ga ima)
data class LastEventUi(
    val id: String,
    val type: String,
    val playerNumber: Int?
)

data class TeamUi(
    val name: String,
    val score: Int,
    val teamFoulsInQuarter: Int,
    val teamFoulsByQuarter: List<Int> = List(4) { 0 },   // ekipni faulovi po četvrtinama (1.-4., produžeci u 4.)
    val inBonus: Boolean,
    val timeoutsUsedFirstHalf: Int,
    val timeoutsUsedSecondHalf: Int,
    val timeoutsUsedOvertime: Int,
    // minute iskorištenih timeouta po poluvremenu (null ako minuta nije poznata)
    val timeoutMinutesFirstHalf: List<Int?> = emptyList(),
    val timeoutMinutesSecondHalf: List<Int?> = emptyList(),
    val timeoutMinutesOvertime: List<Int?> = emptyList(),
    val hccUsed: List<String>,   // npr. "Q1 7"
    val coaches: List<CoachUi>,   // npr. "HC", "AC"
    val players: List<PlayerUi>
)

data class PlayerUi(
    val number: Int,
    val name: String,
    val points: Int,
    val fouls: Int,
    val onCourt: Boolean,
    val disqualified: Boolean = false,
    val id: Int = 0,
    // podaci koje koristi classic prikaz
    val licenseNumber: String? = null,
    val isCaptain: Boolean = false,
    val isStarter: Boolean = false,
    val enteredGame: Boolean = false,    // ušao je u igru zamjenom
    val foulList: List<FoulUi> = emptyList()
)

data class CoachUi(
    val role: String,      // "HC" ili "AC"
    val name: String?,      // null ako ime nije poznato
    val id: Int = 0,        // id trenera s poslužitelja (treba za HCC)
    val disqualified: Boolean = false,
    val licenseNumber: String? = null,
    val foulList: List<FoulUi> = emptyList()
)

// Jedan faul: P, T, U, D (igrač) odnosno C, B, D (trener) i četvrtina u kojoj je izrečen
data class FoulUi(
    val type: String,
    val quarter: Int
)

// Privremeni podaci za pregled ekrana (do KOSH-106)
val previewMatchState = MatchUiState(
    homeTeam = TeamUi(
        name = "KK Varaždin U14",
        score = 34,
        teamFoulsInQuarter = 4,
        inBonus = true,
        timeoutsUsedFirstHalf = 1,
        timeoutsUsedSecondHalf = 0,
        timeoutsUsedOvertime = 0,
        hccUsed = emptyList(),
        coaches = listOf(CoachUi("HC", "Zoran Kovač"), CoachUi("AC", null)),
        players = listOf(
            PlayerUi(10, "Ivan Horvat", 8, 2, true),
            PlayerUi(35, "Marko Kovač", 6, 1, true),
            PlayerUi(6, "Luka Babić", 4, 3, true),
            PlayerUi(77, "Petar Novak", 6, 0, true),
            PlayerUi(4, "Filip Jurić", 10, 1, true),
            PlayerUi(9, "Dario Marić", 0, 0, false),
            PlayerUi(55, "Tomislav Vuk", 0, 5, false, disqualified = true),
            PlayerUi(2, "Mario Perić", 0, 0, false),
            PlayerUi(99, "Karlo Lukić", 0, 0, false),
            PlayerUi(12, "Davor Knez", 0, 0, false)
        )
    ),
    awayTeam = TeamUi(
        name = "KK Trnovec U12",
        score = 66,
        teamFoulsInQuarter = 2,
        inBonus = false,
        timeoutsUsedFirstHalf = 2,
        timeoutsUsedSecondHalf = 0,
        timeoutsUsedOvertime = 0,
        hccUsed = listOf("Q1 7"),
        coaches = listOf(CoachUi("HC", null), CoachUi("AC", null)),
        players = listOf(
            PlayerUi(35, "Josip Šimić", 7, 1, true),
            PlayerUi(2, "Ante Perić", 5, 2, true),
            PlayerUi(22, "Nikola Pavić", 3, 0, true),
            PlayerUi(86, "Karlo Bošnjak", 4, 1, true),
            PlayerUi(1, "Matej Lukić", 0, 0, true),
            PlayerUi(9, "David Knez", 0, 0, false),
            PlayerUi(55, "Ivan Šarić", 0, 0, false),
            PlayerUi(3, "Toni Matić", 0, 0, false),
            PlayerUi(99, "Luka Rukavina", 0, 0, false),
            PlayerUi(12, "Marin Tomić", 0, 0, false),
            PlayerUi(7, "Jakov Barić", 0, 0, false),
            PlayerUi(0, "Roko Vidić", 0, 0, false)
        )
    ),
    quarter = 1
)