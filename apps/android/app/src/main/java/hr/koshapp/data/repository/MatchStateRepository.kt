package hr.koshapp.data.repository

import hr.koshapp.data.model.MatchStateDto
import hr.koshapp.data.remote.MatchStateApiService
import kotlinx.coroutines.CoroutineDispatcher
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlin.coroutines.cancellation.CancellationException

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
}