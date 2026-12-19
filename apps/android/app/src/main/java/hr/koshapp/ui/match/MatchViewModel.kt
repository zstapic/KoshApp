package hr.koshapp.ui.match

import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import hr.koshapp.data.remote.RetrofitClient
import hr.koshapp.data.repository.MatchStateRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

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

    init {
        load()
    }

    fun load() {
        _uiState.value = MatchScreenState.Loading
        viewModelScope.launch {
            repository.getMatchState(matchId)
                .onSuccess { _uiState.value = MatchScreenState.Success(it.toUi()) }
                .onFailure { _uiState.value = MatchScreenState.Error }
        }
    }

    companion object {
        fun factory(matchId: Int): ViewModelProvider.Factory = viewModelFactory {
            initializer {
                MatchViewModel(matchId, MatchStateRepository(RetrofitClient.matchStateApi))
            }
        }
    }
}