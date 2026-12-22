package hr.koshapp.ui.match

enum class TeamSide { Home, Away }

// Igrač kojeg je zapisničar dodirnuo na terenu
data class SelectedPlayer(val side: TeamSide, val playerId: Int)

// Zamjena u tijeku: ekipa i odabrani igrači (null dok nisu odabrani)
data class SubstitutionDraft(val side: TeamSide, val outId: Int? = null, val inId: Int? = null)

// (Pomoćni) Trener ili igrač klupe kojeg je zapisničar dodirnuo
sealed interface BenchSelection {
    val side: TeamSide
    data class Player(override val side: TeamSide, val playerId: Int) : BenchSelection
    data class Coach(override val side: TeamSide, val coachId: Int) : BenchSelection
}

// API tipovi prekršaja trenera i klupe. PROVJERI da odgovaraju backendu!
object BenchFoulType {
    const val COACH_TECHNICAL = "foul_coach_technical"   // C
    const val BENCH_TECHNICAL = "foul_bench_technical"   // B
    const val DISQUALIFYING = "foul_disqualifying"       // D
}

//Error
class EventError(val text: String?)