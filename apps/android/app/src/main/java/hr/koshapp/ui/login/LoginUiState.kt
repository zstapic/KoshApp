package hr.koshapp.ui.login

import androidx.annotation.StringRes

data class LoginUiState(
    val username: String = "",
    val password: String = "",
    val isLoading: Boolean = false,
    @get:StringRes val errorRes: Int? = null,
    val loggedIn: Boolean = false
)