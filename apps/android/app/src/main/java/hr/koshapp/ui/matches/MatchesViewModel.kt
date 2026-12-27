package hr.koshapp.ui.matches

import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import hr.koshapp.data.remote.RetrofitClient
import hr.koshapp.data.repository.MatchesRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

class MatchesViewModel(private val repository: MatchesRepository) : ViewModel() {

    private val _uiState = MutableStateFlow(MatchesUiState())
    val uiState: StateFlow<MatchesUiState> = _uiState.asStateFlow()

    // Poziva se pri svakom otvaranju popisa, da završena utakmica prijeđe u odigrane.
    fun refresh() {
        loadUpcoming()
        loadPlayed()
    }

    fun loadUpcoming() {
        _uiState.update { it.copy(upcoming = it.upcoming.copy(isLoading = true, error = null)) }
        viewModelScope.launch {
            repository.getNadolazece()
                .onSuccess { list ->
                    _uiState.update {
                        it.copy(upcoming = MatchesTabState(isLoading = false, matches = list.map { m -> m.toUpcomingUi() }))
                    }
                }
                .onFailure {
                    _uiState.update {
                        it.copy(upcoming = it.upcoming.copy(isLoading = false, error = "Greška pri učitavanju utakmica."))
                    }
                }
        }
    }

    fun loadPlayed() {
        _uiState.update { it.copy(played = it.played.copy(isLoading = true, error = null)) }
        viewModelScope.launch {
            repository.getOdigrane()
                .onSuccess { list ->
                    _uiState.update {
                        it.copy(played = MatchesTabState(isLoading = false, matches = list.map { m -> m.toPlayedUi() }))
                    }
                }
                .onFailure {
                    _uiState.update {
                        it.copy(played = it.played.copy(isLoading = false, error = "Greška pri učitavanju utakmica."))
                    }
                }
        }
    }

    companion object {
        val Factory: ViewModelProvider.Factory = viewModelFactory {
            initializer {
                MatchesViewModel(
                    MatchesRepository(RetrofitClient.matchesApi)
                )
            }
        }
    }
}