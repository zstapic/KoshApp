package hr.koshapp.data.local

import android.content.Context

class TokenStorage(context: Context) {

    private val prefs = context.getSharedPreferences("koshapp_auth", Context.MODE_PRIVATE)

    fun saveToken(token: String) = prefs.edit().putString(KEY_TOKEN, token).apply()

    fun getToken(): String? = prefs.getString(KEY_TOKEN, null)

    fun clear() = prefs.edit().remove(KEY_TOKEN).apply()

    private companion object {
        const val KEY_TOKEN = "token"
    }
}