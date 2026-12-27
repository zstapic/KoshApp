package hr.koshapp.data.repository

import hr.koshapp.data.model.Utakmica
import hr.koshapp.data.remote.MatchesApiService
import kotlinx.coroutines.CoroutineDispatcher
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlin.coroutines.cancellation.CancellationException

class MatchesRepository (
    private val api: MatchesApiService,
    private val ioDispatcher: CoroutineDispatcher = Dispatchers.IO
){
    suspend fun getOdigrane(): Result<List<Utakmica>> =
        withContext(ioDispatcher){
            try {
                Result.success(api.getOdigrane())
            } catch (e: CancellationException){
                throw e
            }catch (e: Exception){
                Result.failure(e)
            }
        }

    suspend fun getNadolazece(): Result<List<Utakmica>> =
        withContext(ioDispatcher){
            try {
                Result.success(api.getNadolazece())
            }catch (e: CancellationException){
                throw e
            }catch (e: Exception){
                Result.failure(e)
            }
        }
}