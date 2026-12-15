package hr.koshapp.data.repository

import hr.koshapp.data.model.LoginRequest
import hr.koshapp.data.model.LoginResponse
import hr.koshapp.data.remote.AuthApiService
import kotlinx.coroutines.CoroutineDispatcher
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlin.coroutines.cancellation.CancellationException

class AuthRepository(
    private val api: AuthApiService,
    private val ioDispatcher: CoroutineDispatcher = Dispatchers.IO
) {

    suspend fun login(username: String, password: String): Result<LoginResponse> =
        withContext(ioDispatcher) {
            try {
                val request = LoginRequest(
                    username = username,
                    password = password,
                    deviceName = DEVICE_NAME,
                    client = CLIENT_TABLET
                )
                Result.success(api.login(request))
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                Result.failure(e)
            }
        }

    private companion object {
        const val DEVICE_NAME = "KoshApp tablet"
        const val CLIENT_TABLET = "tablet"
    }
}