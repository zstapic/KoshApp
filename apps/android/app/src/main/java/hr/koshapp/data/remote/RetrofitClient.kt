package hr.koshapp.data.remote

import hr.koshapp.BuildConfig
import okhttp3.Interceptor
import okhttp3.OkHttpClient
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit

object RetrofitClient {

    // Postavlja se u KoshApplication; vraća spremljeni token ili null.
    @Volatile
    var tokenProvider: () -> String? = { null }

    private val authInterceptor = Interceptor { chain ->
        val token = tokenProvider()
        val request = if (token != null) {
            chain.request().newBuilder()
                .header("Authorization", "Bearer $token")
                .build()
        } else {
            chain.request()
        }
        chain.proceed(request)
    }

    private val okHttpClient = OkHttpClient.Builder()
        .addInterceptor(authInterceptor)
        .connectTimeout(10, TimeUnit.SECONDS)
        .readTimeout(10, TimeUnit.SECONDS)
        .build()

    private val retrofit = Retrofit.Builder()
        .baseUrl(BuildConfig.BASE_URL)
        .client(okHttpClient)
        .addConverterFactory(GsonConverterFactory.create())
        .build()

    val healthApi: HealthApiService by lazy {
        retrofit.create(HealthApiService::class.java)
    }

    val authApi: AuthApiService by lazy {
        retrofit.create(AuthApiService::class.java)
    }

    val matchesApi : MatchesApiService by lazy{
        retrofit.create(MatchesApiService::class.java)
    }

    val matchStateApi: MatchStateApiService by lazy {
        retrofit.create(MatchStateApiService::class.java)
    }
}
