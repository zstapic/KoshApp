package hr.koshapp.data.local

import android.content.Context

class TokenStorage(context: Context) {

    private val prefs = context.getSharedPreferences("koshapp_auth", Context.MODE_PRIVATE)

    fun saveToken(token: String) = prefs.edit().putString(KEY_TOKEN, token).apply()

    fun getToken(): String? = prefs.getString(KEY_TOKEN, null)

    fun saveUser(id: Long, username: String, role: String) {
        prefs.edit()
            .putLong(KEY_USER_ID, id)
            .putString(KEY_USERNAME, username)
            .putString(KEY_ROLE, role)
            .apply()
    }

    fun getUserId(): Long? =
        if (prefs.contains(KEY_USER_ID)) prefs.getLong(KEY_USER_ID, 0L) else null

    fun getUsername(): String? = prefs.getString(KEY_USERNAME, null)

    fun getRole(): String? = prefs.getString(KEY_ROLE, null)

    fun clear() = prefs.edit().clear().apply()

    private companion object {
        const val KEY_TOKEN = "token"
        const val KEY_USER_ID = "user_id"
        const val KEY_USERNAME = "username"
        const val KEY_ROLE = "role"
    }
}