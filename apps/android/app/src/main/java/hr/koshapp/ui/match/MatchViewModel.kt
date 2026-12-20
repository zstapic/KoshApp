package hr.koshapp.ui.match

import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import hr.koshapp.data.model.MatchEventRequest
import hr.koshapp.data.remote.RetrofitClient
import hr.koshapp.data.repository.EventRejectedException
import hr.koshapp.data.repository.MatchStateRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import java.util.UUID

sealed interface MatchScreenState {
    data object Loading : MatchScreenState
    data object Error : MatchScreenState
    data class Success(val match: MatchUiState) : MatchScreenState
}

class MatchViewModel(
    private val matchId: Int,
    private val repository: MatchStateRepository
) : ViewModel() {

    private val _uiState = MutableStateFlow<MatchScreenState>(MatchScreenState.Loading)
    val uiState: StateFlow<MatchScreenState> = _uiState.asStateFlow()

    private val _selected = MutableStateFlow<SelectedPlayer?>(null)
    val selected: StateFlow<SelectedPlayer?> = _selected.asStateFlow()

    // ekipa za koju je otvoren popup izbora minute timeouta (null ako popup nije otvoren)
    private val _timeoutTeam = MutableStateFlow<TeamSide?>(null)
    val timeoutTeam: StateFlow<TeamSide?> = _timeoutTeam.asStateFlow()

    private val _sending = MutableStateFlow(false)
    val sending: StateFlow<Boolean> = _sending.asStateFlow()

    private val _error = MutableStateFlow<EventError?>(null)
    val error: StateFlow<EventError?> = _error.asStateFlow()

    // Događaj koji je poslan, a nismo dobili odgovor (npr. nestalo je mreže).
    // Kod ponovnog pokušaja šaljemo isti id, pa poslužitelj ne napravi duplikat.
    private var pending: PendingEvent? = null

    init {
        load()
    }

    fun load() {
        _uiState.value = MatchScreenState.Loading
        _selected.value = null
        _timeoutTeam.value = null
        viewModelScope.launch {
            repository.getMatchState(matchId)
                .onSuccess { _uiState.value = MatchScreenState.Success(it.toUi()) }
                .onFailure { _uiState.value = MatchScreenState.Error }
        }
    }

    // Dodir na igrača otvara popup za tog igrača.
    fun onPlayerClick(side: TeamSide, playerId: Int) {
        _error.value = null
        _selected.value = SelectedPlayer(side, playerId)
    }

    // Zatvaranje popupa.
    fun clearSelection() {
        _error.value = null
        _selected.value = null
    }

    // Dodir na slobodno polje timeouta otvara popup za izbor minute.
    fun onTimeoutClick(side: TeamSide) {
        _error.value = null
        _timeoutTeam.value = side
    }

    fun clearTimeoutPicker() {
        _error.value = null
        _timeoutTeam.value = null
    }

    // Koš za odabranog igrača.
    fun onScore(points: Int) {
        val player = _selected.value ?: return
        send("score_$points", player.side, playerId = player.playerId)
    }

    // Faul za odabranog igrača (foul_personal, foul_technical, ...).
    fun onFoul(type: String) {
        val player = _selected.value ?: return
        send(type, player.side, playerId = player.playerId)
    }
    // Timeout odabrane ekipe u odabranoj minuti.
    fun onTimeout(minute: Int) {
        val side = _timeoutTeam.value ?: return
        send("timeout", side, minute = minute)
    }

    // Zajednički put za sve vrste događaja: nova vrsta je samo drugačiji type i polja.
    private fun send(type: String, side: TeamSide, playerId: Int? = null, minute: Int? = null) {
        val current = _uiState.value as? MatchScreenState.Success ?: return
        if (_sending.value) return

        val body = EventBody(
            type = type,
            team = if (side == TeamSide.Home) "home" else "away",
            playerId = playerId,
            minute = minute,
            quarter = current.match.quarter
        )

        // ponovni pokušaj istog događaja koristi isti id, pa nema duplikata
        val event = pending?.takeIf { it.body == body }
            ?: PendingEvent(UUID.randomUUID().toString(), body)
        pending = event

        _sending.value = true
        viewModelScope.launch {
            repository.addEvent(
                matchId,
                MatchEventRequest(
                    id = event.id,
                    type = body.type,
                    team = body.team,
                    playerId = body.playerId,
                    quarter = body.quarter,
                    minute = body.minute
                )
            )
                .onSuccess {
                    pending = null
                    _selected.value = null
                    _timeoutTeam.value = null
                    _uiState.value = MatchScreenState.Success(it.toUi())
                }
                .onFailure { e ->
                    if (e is EventRejectedException) {
                        // poslužitelj je odgovorio, pa ovaj događaj više ne ponavljamo
                        pending = null
                        _error.value = EventError(e.serverMessage)
                    } else {
                        _error.value = EventError(null)
                    }
                }
            _sending.value = false
        }
    }

    fun clearError() {
        _error.value = null
    }

    private data class EventBody(
        val type: String,
        val team: String,
        val playerId: Int?,
        val minute: Int?,
        val quarter: Int
    )

    private data class PendingEvent(val id: String, val body: EventBody)

    companion object {
        fun factory(matchId: Int): ViewModelProvider.Factory = viewModelFactory {
            initializer {
                MatchViewModel(matchId, MatchStateRepository(RetrofitClient.matchStateApi))
            }
        }
    }
}