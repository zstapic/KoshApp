package hr.koshapp.data.repository

import com.google.gson.Gson
import hr.koshapp.data.model.ApiErrorBody
import hr.koshapp.data.model.MatchEventRequest
import hr.koshapp.data.model.MatchStateDto
import hr.koshapp.data.remote.MatchStateApiService
import kotlinx.coroutines.CoroutineDispatcher
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import retrofit2.HttpException
import kotlin.coroutines.cancellation.CancellationException

// Poslužitelj je odgovorio i odbio događaj (npr. 409 ili 422).
// serverMessage je poruka s poslužitelja, a null ako je ne želimo prikazati.
class EventRejectedException(
    val httpCode: Int,
    val serverMessage: String?
) : Exception(serverMessage)

class MatchStateRepository(
    private val api: MatchStateApiService,
    private val ioDispatcher: CoroutineDispatcher = Dispatchers.IO
) {
    suspend fun getMatchState(matchId: Int): Result<MatchStateDto> =
        withContext(ioDispatcher) {
            try {
                Result.success(api.getMatchState(matchId).data)
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                Result.failure(e)
            }
        }

    // Završava utakmicu; vraća njezino konačno stanje. Ponovljeni zahtjev je siguran.
    suspend fun finishMatch(matchId: Int): Result<MatchStateDto> =
        withContext(ioDispatcher) {
            try {
                Result.success(api.finishMatch(matchId).state)
            } catch (e: CancellationException) {
                throw e
            } catch (e: HttpException) {
                Result.failure(EventRejectedException(e.code(), readMessage(e)))
            } catch (e: Exception) {
                Result.failure(e)
            }
        }

    // Vraća novo stanje utakmice iz odgovora poslužitelja.
    suspend fun addEvent(matchId: Int, request: MatchEventRequest): Result<MatchStateDto> =
        withContext(ioDispatcher) {
            try {
                Result.success(api.addEvent(matchId, request).state)
            } catch (e: CancellationException) {
                throw e
            } catch (e: HttpException) {
                Result.failure(EventRejectedException(e.code(), readMessage(e)))
            } catch (e: Exception) {
                Result.failure(e)
            }
        }

    // Poništava zadnji događaj; vraća novo stanje utakmice.
    suspend fun undoEvent(matchId: Int, eventId: String): Result<MatchStateDto> =
        withContext(ioDispatcher) {
            try {
                Result.success(api.undoEvent(matchId, eventId).state)
            } catch (e: CancellationException) {
                throw e
            } catch (e: HttpException) {
                Result.failure(EventRejectedException(e.code(), readMessage(e)))
            } catch (e: Exception) {
                Result.failure(e)
            }
        }

    // Poruku pokazujemo samo za pravila igre (409) i neispravan unos (422).
    private fun readMessage(e: HttpException): String? {
        if (e.code() != 409 && e.code() != 422) return null
        return runCatching {
            val body = e.response()?.errorBody()?.string()
            Gson().fromJson(body, ApiErrorBody::class.java)?.message
        }.getOrNull()
    }
}