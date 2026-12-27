package hr.koshapp

import android.app.Application
import hr.koshapp.data.local.TokenStorage
import hr.koshapp.data.remote.RetrofitClient

class KoshApplication : Application() {

    lateinit var tokenStorage: TokenStorage
        private set

    override fun onCreate() {
        super.onCreate()
        tokenStorage = TokenStorage(this)
        RetrofitClient.tokenProvider = { tokenStorage.getToken() }
    }
}