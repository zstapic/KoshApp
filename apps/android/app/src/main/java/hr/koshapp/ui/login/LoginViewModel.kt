package hr.koshapp.ui.login

import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.google.gson.JsonParseException
import hr.koshapp.KoshApplication
import hr.koshapp.R
import hr.koshapp.data.remote.RetrofitClient
import hr.koshapp.data.repository.AuthRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import retrofit2.HttpException
import java.io.IOException
import java.net.SocketTimeoutException

class LoginViewModel(
    private val repository: AuthRepository
) : ViewModel() {

    private val _uiState = MutableStateFlow(LoginUiState())
    val uiState: StateFlow<LoginUiState> = _uiState.asStateFlow()

    fun onUsernameChange(value: String) =
        _uiState.update { it.copy(username = value, errorRes = null) }

    fun onPasswordChange(value: String) =
        _uiState.update { it.copy(password = value, errorRes = null) }

    fun login() {
        val state = _uiState.value
        if (state.isLoading) return
        if (state.username.isBlank() || state.password.isBlank()) {
            _uiState.update { it.copy(errorRes = R.string.login_error_empty) }
            return
        }
        _uiState.update { it.copy(isLoading = true, errorRes = null) }
        viewModelScope.launch {
            repository.login(state.username.trim(), state.password).fold(
                onSuccess = { _uiState.update { s -> s.copy(isLoading = false, loggedIn = true) } },
                onFailure = { e ->
                    _uiState.update { s -> s.copy(isLoading = false, errorRes = e.toErrorRes()) }
                }
            )
        }
    }

    private fun Throwable.toErrorRes(): Int = when (this) {
        is HttpException -> when (code()) {
            401 -> R.string.login_error_invalid_credentials
            403 -> R.string.login_error_role_not_allowed
            else -> R.string.error_unknown
        }
        is SocketTimeoutException -> R.string.error_timeout
        is JsonParseException -> R.string.error_invalid_response
        is IOException -> R.string.error_no_connection
        else -> R.string.error_unknown
    }

    fun onLoggedInHandled() {
        _uiState.update { LoginUiState() }
    }

    companion object {
        val Factory: ViewModelProvider.Factory = viewModelFactory {
            initializer {
                val app = this[ViewModelProvider.AndroidViewModelFactory.APPLICATION_KEY]
                        as KoshApplication
                LoginViewModel(AuthRepository(RetrofitClient.authApi, app.tokenStorage))
            }
        }
    }
}