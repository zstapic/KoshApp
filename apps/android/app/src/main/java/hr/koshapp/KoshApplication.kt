package hr.koshapp

import android.app.Application
import hr.koshapp.data.local.MatchViewModeStorage
import hr.koshapp.data.local.TokenStorage
import hr.koshapp.data.remote.RetrofitClient

class KoshApplication : Application() {

    lateinit var tokenStorage: TokenStorage
        private set

    lateinit var viewModeStorage: MatchViewModeStorage
        private set

    override fun onCreate() {
        super.onCreate()
        tokenStorage = TokenStorage(this)
        viewModeStorage = MatchViewModeStorage(this)
        RetrofitClient.tokenProvider = { tokenStorage.getToken() }
    }
}