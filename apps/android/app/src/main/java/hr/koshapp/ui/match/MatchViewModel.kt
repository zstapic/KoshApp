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

    // Koš za odabranog igrača. Nove vrste događaja (faul, timeout...) idu istim putem:
    // samo drugačiji type u zahtjevu.
    fun onScore(points: Int) {
        val current = _uiState.value as? MatchScreenState.Success ?: return
        val player = _selected.value ?: return
        if (_sending.value) return

        val type = "score_$points"
        val team = if (player.side == TeamSide.Home) "home" else "away"
        val quarter = current.match.quarter

        val old = pending
        val event = if (
            old != null && old.type == type && old.team == team &&
            old.playerId == player.playerId && old.quarter == quarter
        ) {
            old
        } else {
            PendingEvent(UUID.randomUUID().toString(), type, team, player.playerId, quarter)
        }
        pending = event

        _sending.value = true
        viewModelScope.launch {
            repository.addEvent(
                matchId,
                MatchEventRequest(event.id, event.type, event.team, event.playerId, event.quarter)
            )
                .onSuccess {
                    pending = null
                    _selected.value = null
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

    private data class PendingEvent(
        val id: String,
        val type: String,
        val team: String,
        val playerId: Int,
        val quarter: Int
    )

    companion object {
        fun factory(matchId: Int): ViewModelProvider.Factory = viewModelFactory {
            initializer {
                MatchViewModel(matchId, MatchStateRepository(RetrofitClient.matchStateApi))
            }
        }
    }
}