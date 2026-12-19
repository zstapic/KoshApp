package hr.koshapp.ui.match

enum class TeamSide { Home, Away }

// Igrač kojeg je zapisničar dodirnuo na terenu
data class SelectedPlayer(val side: TeamSide, val playerId: Int)

class EventError(val text: String?)