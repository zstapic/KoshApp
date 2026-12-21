package hr.koshapp.ui.match

enum class TeamSide { Home, Away }

// Igrač kojeg je zapisničar dodirnuo na terenu
data class SelectedPlayer(val side: TeamSide, val playerId: Int)

// Zamjena u tijeku: ekipa i odabrani igrači (null dok nisu odabrani)
data class SubstitutionDraft(val side: TeamSide, val outId: Int? = null, val inId: Int? = null)

class EventError(val text: String?)