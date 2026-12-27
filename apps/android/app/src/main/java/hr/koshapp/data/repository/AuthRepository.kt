package hr.koshapp.data.repository

import com.google.gson.JsonParseException
import hr.koshapp.data.local.TokenStorage
import hr.koshapp.data.model.LoginRequest
import hr.koshapp.data.model.LoginResponse
import hr.koshapp.data.remote.AuthApiService
import kotlinx.coroutines.CoroutineDispatcher
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlin.coroutines.cancellation.CancellationException

class AuthRepository(
    private val api: AuthApiService,
    private val tokenStorage: TokenStorage,
    private val ioDispatcher: CoroutineDispatcher = Dispatchers.IO
) {

    fun isLoggedIn(): Boolean = tokenStorage.getToken() != null

    suspend fun login(username: String, password: String): Result<LoginResponse> =
        withContext(ioDispatcher) {
            try {
                val request = LoginRequest(
                    username = username,
                    password = password,
                    deviceName = DEVICE_NAME,
                    client = CLIENT_TABLET
                )
                val response = api.login(request)
                val token = response.token ?: throw JsonParseException("Odgovor ne sadrži token")
                tokenStorage.saveToken(token)
                response.user?.let { user ->
                    val userId = user.id
                    val userName = user.username
                    val userRole = user.role
                    if (userId != null && userName != null && userRole != null) {
                        tokenStorage.saveUser(userId, userName, userRole)
                    }
                }
                Result.success(response)
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                Result.failure(e)
            }
        }

    /** Odjava uvijek briše lokalni token, čak i ako server nije dostupan. */
    suspend fun logout() = withContext(ioDispatcher) {
        try {
            api.logout()
        } catch (e: CancellationException) {
            throw e
        } catch (e: Exception) {
            // nema veze ili je token već nevažeći: svejedno brišemo lokalno
        }
        tokenStorage.clear()
    }

    private companion object {
        const val DEVICE_NAME = "KoshApp tablet"
        const val CLIENT_TABLET = "tablet"
    }
}