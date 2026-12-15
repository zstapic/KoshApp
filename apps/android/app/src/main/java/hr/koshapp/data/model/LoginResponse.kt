package hr.koshapp.data.model

import com.google.gson.annotations.SerializedName

data class LoginResponse(
    val token: String?,
    @SerializedName("token_type") val tokenType: String?,
    @SerializedName("expires_at") val expiresAt: String?,
    val user: LoginUser?
)

data class LoginUser(
    val id: Long?,
    val username: String?,
    val role: String?
)