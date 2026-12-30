package hr.koshapp.ui.match

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import hr.koshapp.R

// Classic prikaz (preslika službenog FIBA zapisnika). Za sada je privremeni ekran koji
// samo dokazuje da su svi podaci već u MatchUiState i da se prikaz može prebaciti.
@Composable
fun ClassicMatchScreen(
    state: MatchUiState,
    onSwitchView: () -> Unit,
    modifier: Modifier = Modifier
) {
    Box(modifier.fillMaxSize()) {
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(24.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp)
        ) {
            Text(stringResource(R.string.match_classic_title), fontSize = 28.sp, fontWeight = FontWeight.Bold)
            Text(stringResource(R.string.match_classic_placeholder), fontSize = 18.sp)
            Text(
                "${state.homeTeam.name}  ${state.homeTeam.score} : ${state.awayTeam.score}  ${state.awayTeam.name}",
                fontSize = 22.sp,
                fontWeight = FontWeight.Bold
            )
            TeamFoulsByQuarter(state.homeTeam)
            TeamFoulsByQuarter(state.awayTeam)
        }

        val modernLabel = stringResource(R.string.match_view_modern)
        MatchMenuButton(
            items = listOf(MatchMenuItem(modernLabel, onSwitchView)),
            modifier = Modifier
                .align(Alignment.TopEnd)
                .padding(top = 12.dp, end = 12.dp)
        )
    }
}

@Composable
private fun TeamFoulsByQuarter(team: TeamUi) {
    Text(
        stringResource(R.string.match_classic_team_fouls, team.name, team.teamFoulsByQuarter.joinToString(" | ")),
        fontSize = 18.sp
    )
}