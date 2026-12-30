package hr.koshapp.ui.match

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewmodel.compose.viewModel
import hr.koshapp.KoshApplication
import hr.koshapp.R
import hr.koshapp.data.local.MatchViewModeStorage

@Composable
fun MatchRoute(
    matchId: Int,
    modifier: Modifier = Modifier,
    viewModeStorage: MatchViewModeStorage = (LocalContext.current.applicationContext as KoshApplication).viewModeStorage,
    viewModel: MatchViewModel = viewModel(
        key = "match_$matchId",
        factory = MatchViewModel.factory(matchId)
    )
) {
    val state by viewModel.uiState.collectAsStateWithLifecycle()
    val selected by viewModel.selected.collectAsStateWithLifecycle()
    val sending by viewModel.sending.collectAsStateWithLifecycle()
    val error by viewModel.error.collectAsStateWithLifecycle()
    val timeoutTeam by viewModel.timeoutTeam.collectAsStateWithLifecycle()
    val hccTeam by viewModel.hccTeam.collectAsStateWithLifecycle()
    val substitution by viewModel.substitution.collectAsStateWithLifecycle()
    val benchSelection by viewModel.benchSelection.collectAsStateWithLifecycle()
    val confirmFinish by viewModel.confirmFinish.collectAsStateWithLifecycle()
    val confirmEndQuarter by viewModel.confirmEndQuarter.collectAsStateWithLifecycle()
    val confirmUndo by viewModel.confirmUndo.collectAsStateWithLifecycle()
    val defaultError = stringResource(R.string.match_event_error)

    // odabrani prikaz se pamti na uređaju
    var viewMode by remember { mutableStateOf(viewModeStorage.getViewMode()) }
    val onSwitchView: () -> Unit = {
        viewMode = viewMode.next()
        viewModeStorage.saveViewMode(viewMode)
    }

    when (val s = state) {
        MatchScreenState.Loading -> Column(
            modifier = modifier.fillMaxSize(),
            verticalArrangement = Arrangement.Center,
            horizontalAlignment = Alignment.CenterHorizontally
        ) { CircularProgressIndicator() }

        MatchScreenState.Error -> Column(
            modifier = modifier.fillMaxSize(),
            verticalArrangement = Arrangement.Center,
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            Text(stringResource(R.string.match_load_error), fontSize = 25.sp)
            Button(onClick = viewModel::load) {
                Text(stringResource(R.string.pokusaj_ponovo), fontSize = 20.sp)
            }
        }

        is MatchScreenState.Success -> when (viewMode) {
            // novi prikaz = jedna nova grana ovdje i novi composable
            MatchViewMode.Modern -> MatchContent(
                state = s.match,
                modifier = modifier,
                selectedPlayer = selected,
                sending = sending,
                onPlayerClick = viewModel::onPlayerClick,
                onScore = viewModel::onScore,
                onFoul = viewModel::onFoul,
                onDismissPlayer = viewModel::clearSelection,
                benchSelection = benchSelection,
                onBenchPlayerClick = viewModel::onBenchPlayerClick,
                onCoachClick = viewModel::onCoachClick,
                onBenchFoul = viewModel::onBenchFoul,
                onDismissBench = viewModel::clearBenchSelection,
                timeoutTeam = timeoutTeam,
                onTimeoutClick = viewModel::onTimeoutClick,
                onTimeout = viewModel::onTimeout,
                onDismissTimeout = viewModel::clearTimeoutPicker,
                hccTeam = hccTeam,
                onHccClick = viewModel::onHccClick,
                onHcc = viewModel::onHcc,
                onDismissHcc = viewModel::clearHccPicker,
                substitution = substitution,
                onSubstitutionClick = viewModel::onSubstitutionClick,
                onSubstitutionOut = viewModel::onSubstitutionOut,
                onSubstitutionIn = viewModel::onSubstitutionIn,
                onSubstitutionConfirm = viewModel::onSubstitutionConfirm,
                onDismissSubstitution = viewModel::clearSubstitution,
                confirmFinish = confirmFinish,
                onFinishClick = viewModel::onFinishClick,
                onFinishConfirm = viewModel::onFinishConfirm,
                onDismissFinish = viewModel::clearFinishConfirm,
                confirmEndQuarter = confirmEndQuarter,
                onEndQuarterClick = viewModel::onEndQuarterClick,
                onEndQuarterConfirm = viewModel::onEndQuarterConfirm,
                onDismissEndQuarter = viewModel::clearEndQuarterConfirm,
                onStartNextQuarter = viewModel::onStartNextQuarter,
                confirmUndo = confirmUndo,
                onUndoClick = viewModel::onUndoClick,
                onUndoConfirm = viewModel::onUndoConfirm,
                onDismissUndo = viewModel::clearUndoConfirm,
                onSwitchView = onSwitchView,
                errorText = error?.let { it.text ?: defaultError }
            )
            MatchViewMode.Classic -> ClassicMatchScreen(
                state = s.match,
                onSwitchView = onSwitchView,
                modifier = modifier
            )
        }
    }
}