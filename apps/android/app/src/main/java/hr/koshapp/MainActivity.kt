package hr.koshapp

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Button
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import hr.koshapp.data.remote.RetrofitClient
import hr.koshapp.data.repository.AuthRepository
import hr.koshapp.ui.health.HealthScreen
import hr.koshapp.ui.login.LoginScreen
import hr.koshapp.ui.matches.MatchesScreen
import hr.koshapp.ui.theme.KoshAppTheme
import kotlinx.coroutines.launch
import androidx.activity.compose.BackHandler
import hr.koshapp.ui.match.MatchRoute

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        val app = application as KoshApplication
        val authRepository = AuthRepository(RetrofitClient.authApi, app.tokenStorage)
        setContent {
            KoshAppTheme {
                var loggedIn by remember { mutableStateOf(authRepository.isLoggedIn()) }
                var openMatchId by remember { mutableStateOf<Int?>(null) }
                val scope = rememberCoroutineScope()
                Scaffold(modifier = Modifier.fillMaxSize()) { innerPadding ->
                    if (loggedIn) {
                        val matchId = openMatchId
                        if (matchId != null) {
                            BackHandler { openMatchId = null }
                            MatchRoute(
                                matchId = matchId,
                                modifier = Modifier.padding(innerPadding)
                            )
                        } else {
                            Column(modifier = Modifier.padding(innerPadding)) {
                                Button(
                                    onClick = {
                                        scope.launch {
                                            authRepository.logout()
                                            loggedIn = false
                                        }
                                    },
                                    modifier = Modifier.padding(16.dp)
                                ) { Text(stringResource(R.string.logout_button)) }
                                MatchesScreen(
                                    onPlayedClick = { id -> openMatchId = id },
                                    onUpcomingClick = { id -> openMatchId = id }
                                )
                            }
                        }
                    } else {
                        LoginScreen(
                            onLoggedIn = { loggedIn = true },
                            modifier = Modifier.padding(innerPadding)
                        )
                    }
                }
            }
        }
    }
}