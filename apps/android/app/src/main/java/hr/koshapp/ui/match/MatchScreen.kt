package hr.koshapp.ui.match

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ProvideTextStyle
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.ExperimentalTextApi
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontVariation
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.tooling.preview.Preview
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import hr.koshapp.R

@OptIn(ExperimentalTextApi::class)
internal val InterFamily = FontFamily(
    Font(R.font.inter, FontWeight.Normal,
        variationSettings = FontVariation.Settings(FontWeight.Normal, FontStyle.Normal)),
    Font(R.font.inter, FontWeight.Medium,
        variationSettings = FontVariation.Settings(FontWeight.Medium, FontStyle.Normal)),
    Font(R.font.inter, FontWeight.Bold,
        variationSettings = FontVariation.Settings(FontWeight.Bold, FontStyle.Normal))
)

// Boja obruba odabranog igrača
private val SelectedColor = Color(0xFFFFC107)

// Pozicije igrača na terenu (udio širine, udio visine)
private val homeSlots = listOf(
    0.254f to 0.22f, 0.392f to 0.348f, 0.174f to 0.503f, 0.392f to 0.635f, 0.254f to 0.80f
)
private val awaySlots = listOf(
    0.734f to 0.22f, 0.615f to 0.348f, 0.812f to 0.503f, 0.615f to 0.635f, 0.734f to 0.80f
)

@Composable
fun MatchContent(
    state: MatchUiState,
    modifier: Modifier = Modifier,
    palette: MatchPalette = LightPalette,
    selectedPlayer: SelectedPlayer? = null,
    sending: Boolean = false,
    onPlayerClick: (TeamSide, Int) -> Unit = { _, _ -> },
    onScore: (Int) -> Unit = {},
    onFoul: (String) -> Unit = {},
    onDismissPlayer: () -> Unit = {},
    benchSelection: BenchSelection? = null,
    onBenchPlayerClick: (TeamSide, Int) -> Unit = { _, _ -> },
    onCoachClick: (TeamSide, Int) -> Unit = { _, _ -> },
    onBenchFoul: (String) -> Unit = {},
    onDismissBench: () -> Unit = {},
    timeoutTeam: TeamSide? = null,
    onTimeoutClick: (TeamSide) -> Unit = {},
    onTimeout: (Int) -> Unit = {},
    onDismissTimeout: () -> Unit = {},
    hccTeam: TeamSide? = null,
    onHccClick: (TeamSide) -> Unit = {},
    onHcc: (Int) -> Unit = {},
    onDismissHcc: () -> Unit = {},
    substitution: SubstitutionDraft? = null,
    onSubstitutionClick: (TeamSide) -> Unit = {},
    onSubstitutionOut: (Int) -> Unit = {},
    onSubstitutionIn: (Int) -> Unit = {},
    onSubstitutionConfirm: () -> Unit = {},
    onDismissSubstitution: () -> Unit = {},
    confirmFinish: Boolean = false,
    onFinishClick: () -> Unit = {},
    onFinishConfirm: () -> Unit = {},
    onDismissFinish: () -> Unit = {},
    confirmEndQuarter: Boolean = false,
    onEndQuarterClick: () -> Unit = {},
    onEndQuarterConfirm: () -> Unit = {},
    onDismissEndQuarter: () -> Unit = {},
    onStartNextQuarter: () -> Unit = {},
    confirmUndo: Boolean = false,
    onUndoClick: () -> Unit = {},
    onUndoConfirm: () -> Unit = {},
    onDismissUndo: () -> Unit = {},
    onSwitchView: (() -> Unit)? = null,   // prebacivanje na drugi prikaz; stavka izbornika se ne prikazuje ako je null
    errorText: String? = null
) {
    val quarterLabel = if (state.isOvertime) "OT" else "Q${state.quarter}"
    var showRunningScore by rememberSaveable { mutableStateOf(false) }

    // igrač za kojeg je otvoren popup (null ako popup nije otvoren)
    val popupPlayer = selectedPlayer?.let { sel ->
        val home = sel.side == TeamSide.Home
        val team = if (home) state.homeTeam else state.awayTeam
        team.players.firstOrNull { it.id == sel.playerId }
            ?.let { it to (if (home) palette.home else palette.away) }
    }
    CompositionLocalProvider(LocalMatchPalette provides palette) {
        Box(modifier.fillMaxSize()) {
            Surface(
                modifier = Modifier.fillMaxSize(),
                color = palette.background,
                contentColor = palette.text
            ) {
                ProvideTextStyle(TextStyle(fontFamily = InterFamily)) {
                    Row(
                        modifier = Modifier
                            .fillMaxSize()
                            .padding(12.dp),
                        horizontalArrangement = Arrangement.spacedBy(14.dp)
                    ) {
                        Column(
                            modifier = Modifier
                                .weight(0.68f)
                                .fillMaxHeight(),
                            verticalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            CourtWithPlayers(
                                state = state,
                                selectedPlayer = selectedPlayer,
                                onPlayerClick = onPlayerClick,
                                modifier = Modifier.weight(1f).fillMaxWidth()
                            )
                            BenchRow(state, quarterLabel, onSubstitutionClick, onCoachClick, onBenchPlayerClick)
                        }
                        SidePanel(
                            state = state,
                            quarterLabel = quarterLabel,
                            sending = sending,
                            onTimeoutClick = onTimeoutClick,
                            onHccClick = onHccClick,
                            onRunningScoreClick = { showRunningScore = true },
                            onFinish = onFinishClick,
                            onEndQuarter = onEndQuarterClick,
                            onStartNextQuarter = onStartNextQuarter,
                            modifier = Modifier
                                .weight(0.32f)
                                .fillMaxHeight()
                        )
                    }
                }
            }

            // lijevo dolje, u praznom kutu ekrana
            UndoButton(
                enabled = state.lastEvent != null && !state.isFinished && !sending,
                onClick = onUndoClick,
                modifier = Modifier
                    .align(Alignment.BottomStart)
                    .padding(start = 12.dp, bottom = 12.dp)
            )

            // gore desno, u kutu sivog zaglavlja s imenima ekipa
            val classicLabel = stringResource(R.string.match_view_classic)
            MatchMenuButton(
                items = listOfNotNull(onSwitchView?.let { MatchMenuItem(classicLabel, it) }),
                contentColor = palette.text,
                modifier = Modifier
                    .align(Alignment.TopEnd)
                    .padding(top = 12.dp, end = 12.dp)
            )

            popupPlayer?.let { (player, color) ->
                PlayerActionDialog(
                    player = player,
                    color = color,
                    sending = sending,
                    errorText = errorText,
                    onScore = onScore,
                    onFoul = onFoul,
                    onDismiss = onDismissPlayer
                )
            }

            benchSelection?.let { sel ->
                val home = sel.side == TeamSide.Home
                val team = if (home) state.homeTeam else state.awayTeam
                val person = when (sel) {
                    is BenchSelection.Player -> team.players.firstOrNull { it.id == sel.playerId }
                        ?.let { it.number.toString() to it.name }
                    is BenchSelection.Coach -> team.coaches.firstOrNull { it.id == sel.coachId }
                        ?.let { coach ->
                            coach.role to (coach.name ?: stringResource(
                                if (coach.role == "HC") R.string.match_head_coach
                                else R.string.match_assistant_coach
                            ))
                        }
                }
                person?.let { (label, name) ->
                    BenchFoulDialog(
                        circleLabel = label,
                        name = name,
                        color = if (home) palette.home else palette.away,
                        isHeadCoach = label == "HC",
                        // bez glavnog trenera faul se nema kome upisati
                        enabled = !sending && team.coaches.any { it.role == "HC" },
                        errorText = errorText,
                        onFoul = onBenchFoul,
                        onDismiss = onDismissBench
                    )
                }
            }

            substitution?.let { draft ->
                val home = draft.side == TeamSide.Home
                SubstitutionDialog(
                    team = if (home) state.homeTeam else state.awayTeam,
                    color = if (home) palette.home else palette.away,
                    draft = draft,
                    sending = sending,
                    errorText = errorText,
                    onOut = onSubstitutionOut,
                    onIn = onSubstitutionIn,
                    onConfirm = onSubstitutionConfirm,
                    onDismiss = onDismissSubstitution
                )
            }

            if (confirmFinish) {
                FinishMatchDialog(
                    homeTeam = state.homeTeam,
                    awayTeam = state.awayTeam,
                    sending = sending,
                    errorText = errorText,
                    onConfirm = onFinishConfirm,
                    onDismiss = onDismissFinish
                )
            }

            if (confirmEndQuarter) {
                ConfirmDialog(
                    message = stringResource(R.string.match_end_quarter_confirm, quarterLabel),
                    sending = sending,
                    errorText = errorText,
                    onConfirm = onEndQuarterConfirm,
                    onDismiss = onDismissEndQuarter
                )
            }

            if (confirmUndo) {
                state.lastEvent?.let { event ->
                    ConfirmDialog(
                        message = stringResource(R.string.match_undo_confirm, undoEventLabel(event)),
                        sending = sending,
                        errorText = errorText,
                        onConfirm = onUndoConfirm,
                        onDismiss = onDismissUndo
                    )
                }
            }

            timeoutTeam?.let { side ->
                MinuteDialog(
                    title = stringResource(
                        R.string.match_timeout_team,
                        (if (side == TeamSide.Home) state.homeTeam else state.awayTeam).name
                    ),
                    color = if (side == TeamSide.Home) palette.home else palette.away,
                    maxMinute = if (state.isOvertime || state.quarter > 4) 5 else 10,
                    sending = sending,
                    errorText = errorText,
                    prompt = stringResource(R.string.match_timeout_pick_minute),
                    onPick = onTimeout,
                    onDismiss = onDismissTimeout
                )
            }

            hccTeam?.let { side ->
                MinuteDialog(
                    title = stringResource(
                        R.string.match_hcc_team,
                        (if (side == TeamSide.Home) state.homeTeam else state.awayTeam).name
                    ),
                    color = if (side == TeamSide.Home) palette.home else palette.away,
                    maxMinute = if (state.isOvertime || state.quarter > 4) 5 else 10,
                    sending = sending,
                    errorText = errorText,
                    prompt = stringResource(R.string.match_hcc_pick_minute),
                    onPick = onHcc,
                    onDismiss = onDismissHcc
                )
            }

            if (showRunningScore) {
                RunningScoreSheet(state = state, onDismiss = { showRunningScore = false })
            }
        }
    }
}

// ---------- Popup za igrača na terenu ----------

@Composable
private fun PlayerActionDialog(
    player: PlayerUi,
    color: Color,
    sending: Boolean,
    errorText: String?,
    onScore: (Int) -> Unit,
    onFoul: (String) -> Unit,
    onDismiss: () -> Unit
) {
    val c = LocalMatchPalette.current
    // Običan sloj preko ekrana (ne sistemski Dialog), pa nema animacije otvaranja i zatvaranja.
    BackHandler(onBack = onDismiss)
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Color.Black.copy(alpha = 0.5f))
            .clickable(
                interactionSource = remember { MutableInteractionSource() },
                indication = null,
                onClick = onDismiss
            ),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(8.dp),
            color = c.panel,
            contentColor = c.text,
            // dodir na sam popup ne smije ga zatvoriti
            modifier = Modifier
                .width(460.dp)
                .clickable(
                    interactionSource = remember { MutableInteractionSource() },
                    indication = null,
                    onClick = {}
                )
        ) {
            ProvideTextStyle(TextStyle(fontFamily = InterFamily)) {
                Column(
                    modifier = Modifier.padding(20.dp)
                ) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        PlayerCircle(player.number.toString(), color, size = 48.dp)
                        Text(
                            text = player.name,
                            fontSize = 24.sp,
                            fontWeight = FontWeight.Bold,
                            modifier = Modifier
                                .weight(1f)
                                .padding(horizontal = 12.dp)
                        )
                        Text(
                            text = "✕",
                            fontSize = 28.sp,
                            modifier = Modifier
                                .clickable(onClick = onDismiss)
                                .padding(8.dp)
                        )
                    }
                    Spacer(Modifier.height(20.dp))
                    // Ovdje će kasnije doći gumbi za prekršaje (osobna, tehnička...).
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(16.dp)
                    ) {
                        // lijevi stupac: prekršaji
                        Column(
                            modifier = Modifier.weight(1f),
                            verticalArrangement = Arrangement.spacedBy(10.dp)
                        ) {
                            listOf(
                                "foul_personal" to R.string.foul_personal,
                                "foul_technical" to R.string.foul_technical,
                                "foul_unsportsmanlike" to R.string.foul_unsportsmanlike,
                                "foul_disqualifying" to R.string.foul_disqualifying
                            ).forEach { (type, label) ->
                                GrayButton(
                                    text = stringResource(label),
                                    onClick = { onFoul(type) },
                                    enabled = !sending,
                                    border = BorderStroke(2.dp, c.line),
                                    fontSize = 18.sp,
                                    modifier = Modifier.fillMaxWidth()
                                )
                            }
                        }
                        // desni stupac: koševi
                        Column(
                            modifier = Modifier.weight(1f),
                            verticalArrangement = Arrangement.spacedBy(10.dp)
                        ) {
                            (1..3).forEach { points ->
                                GrayButton(
                                    text = "+$points",
                                    onClick = { onScore(points) },
                                    enabled = !sending,
                                    border = BorderStroke(2.dp, c.line),
                                    fontSize = 28.sp,
                                    contentPadding = PaddingValues(horizontal = 28.dp, vertical = 12.dp),
                                    modifier = Modifier.fillMaxWidth()
                                )
                            }
                        }
                    }
                    if (errorText != null) {
                        Text(
                            text = errorText,
                            color = Color(0xFFD32F2F),
                            fontSize = 16.sp,
                            fontWeight = FontWeight.Bold,
                            modifier = Modifier.padding(top = 16.dp)
                        )
                    }
                }
            }
        }
    }
}

//---------- Popup za faul trenera ------------------
private data class FoulOption(val type: String, val label: Int, val code: String)

private val headCoachOptions = listOf(
    FoulOption(BenchFoulType.COACH_TECHNICAL, R.string.bench_foul_coach_technical, "C"),
    FoulOption(BenchFoulType.BENCH_TECHNICAL, R.string.bench_foul_team_bench, "B"),
    FoulOption(BenchFoulType.DISQUALIFYING, R.string.bench_foul_disqualification, "D")
)

// pomoćni trener i igrač s klupe
private val benchOptions = listOf(
    FoulOption(BenchFoulType.BENCH_TECHNICAL, R.string.bench_foul_technical, "B"),
    FoulOption(BenchFoulType.DISQUALIFYING, R.string.bench_foul_disqualification, "D")
)

@Composable
internal fun BenchFoulDialog(
    circleLabel: String,          // "HC", "AC" ili broj dresa
    name: String,
    color: Color,
    isHeadCoach: Boolean,
    enabled: Boolean,
    errorText: String?,
    onFoul: (String) -> Unit,
    onDismiss: () -> Unit
) {
    val c = LocalMatchPalette.current
    // Običan sloj preko ekrana (ne sistemski Dialog), kao i popup igrača.
    BackHandler(onBack = onDismiss)
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Color.Black.copy(alpha = 0.5f))
            .clickable(
                interactionSource = remember { MutableInteractionSource() },
                indication = null,
                onClick = onDismiss
            ),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(8.dp),
            color = c.panel,
            contentColor = c.text,
            // dodir na sam popup ne smije ga zatvoriti
            modifier = Modifier
                .width(460.dp)
                .clickable(
                    interactionSource = remember { MutableInteractionSource() },
                    indication = null,
                    onClick = {}
                )
        ) {
            ProvideTextStyle(TextStyle(fontFamily = InterFamily)) {
                Column(modifier = Modifier.padding(20.dp)) {
                    Box(Modifier.fillMaxWidth()) {
                        Row(
                            modifier = Modifier
                                .align(Alignment.Center)
                                .padding(horizontal = 48.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            PlayerCircle(circleLabel, color, size = 48.dp)
                            Text(
                                text = name,
                                fontSize = 24.sp,
                                fontWeight = FontWeight.Bold,
                                modifier = Modifier.padding(start = 12.dp)
                            )
                        }
                        Text(
                            text = "✕",
                            fontSize = 28.sp,
                            modifier = Modifier
                                .align(Alignment.TopEnd)
                                .clickable(onClick = onDismiss)
                                .padding(8.dp)
                        )
                    }
                    Spacer(Modifier.height(20.dp))
                    Column(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 32.dp),
                        verticalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        (if (isHeadCoach) headCoachOptions else benchOptions).forEach { option ->
                            Button(
                                onClick = { onFoul(option.type) },
                                enabled = enabled,
                                modifier = Modifier.fillMaxWidth(),
                                border = BorderStroke(2.dp, c.line),
                                shape = RoundedCornerShape(8.dp),
                                colors = ButtonDefaults.buttonColors(
                                    containerColor = c.button,
                                    contentColor = c.buttonText,
                                    disabledContainerColor = c.button.copy(alpha = 0.35f),
                                    disabledContentColor = c.buttonText.copy(alpha = 0.5f)
                                ),
                                contentPadding = PaddingValues(horizontal = 14.dp, vertical = 12.dp)
                            ) {
                                Text(
                                    text = stringResource(option.label),
                                    fontSize = 17.sp,
                                    fontWeight = FontWeight.Bold,
                                    modifier = Modifier.weight(1f)
                                )
                                Text(
                                    text = "(${option.code})",
                                    fontSize = 17.sp,
                                    fontWeight = FontWeight.Bold,
                                    modifier = Modifier.padding(start = 8.dp)
                                )
                            }
                        }
                    }
                    if (errorText != null) {
                        Text(
                            text = errorText,
                            color = Color(0xFFD32F2F),
                            fontSize = 16.sp,
                            fontWeight = FontWeight.Bold,
                            modifier = Modifier.padding(top = 16.dp)
                        )
                    }
                }
            }
        }
    }
}

// ---------- Popup za zamjenu igrača ----------

@Composable
private fun SubstitutionDialog(
    team: TeamUi,
    color: Color,
    draft: SubstitutionDraft,
    sending: Boolean,
    errorText: String?,
    onOut: (Int) -> Unit,
    onIn: (Int) -> Unit,
    onConfirm: () -> Unit,
    onDismiss: () -> Unit
) {
    val c = LocalMatchPalette.current
    val onCourt = team.players.filter { it.onCourt }
    val bench = team.players.filter { !it.onCourt && !it.disqualified }
    // kad je na terenu manje od 5 igrača, igrač koji izlazi nije obavezan
    val outOptional = onCourt.size < 5
    val canConfirm = !sending && draft.inId != null && (draft.outId != null || outOptional)

    BackHandler(onBack = onDismiss)
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Color.Black.copy(alpha = 0.5f))
            .clickable(
                interactionSource = remember { MutableInteractionSource() },
                indication = null,
                onClick = onDismiss
            ),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(8.dp),
            color = c.panel,
            contentColor = c.text,
            modifier = Modifier
                .width(760.dp)
                .clickable(
                    interactionSource = remember { MutableInteractionSource() },
                    indication = null,
                    onClick = {}
                )
        ) {
            ProvideTextStyle(TextStyle(fontFamily = InterFamily)) {
                Column(modifier = Modifier.padding(20.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(
                            text = stringResource(R.string.match_sub_title, team.name),
                            color = color,
                            fontSize = 24.sp,
                            fontWeight = FontWeight.Bold,
                            modifier = Modifier.weight(1f)
                        )
                        Text(
                            text = "✕",
                            fontSize = 28.sp,
                            modifier = Modifier
                                .clickable(onClick = onDismiss)
                                .padding(8.dp)
                        )
                    }
                    Spacer(Modifier.height(16.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(16.dp)) {
                        SubstitutionColumn(
                            title = stringResource(R.string.match_sub_out),
                            players = onCourt,
                            color = color,
                            selectedId = draft.outId,
                            onClick = onOut,
                            modifier = Modifier.weight(1f)
                        )
                        Box(
                            Modifier
                                .width(3.dp)
                                .heightIn(min = 160.dp)
                                .background(c.line)
                        )
                        SubstitutionColumn(
                            title = stringResource(R.string.match_sub_in),
                            players = bench,
                            color = color,
                            selectedId = draft.inId,
                            onClick = onIn,
                            modifier = Modifier.weight(1f)
                        )
                    }
                    if (outOptional) {
                        Text(
                            text = stringResource(R.string.match_sub_out_optional),
                            fontSize = 14.sp,
                            modifier = Modifier.padding(top = 12.dp)
                        )
                    }
                    if (errorText != null) {
                        Text(
                            text = errorText,
                            color = Color(0xFFD32F2F),
                            fontSize = 16.sp,
                            fontWeight = FontWeight.Bold,
                            modifier = Modifier.padding(top = 12.dp)
                        )
                    }
                    Spacer(Modifier.height(16.dp))
                    GrayButton(
                        text = stringResource(R.string.match_sub_confirm),
                        onClick = onConfirm,
                        enabled = canConfirm,
                        border = BorderStroke(2.dp, c.line),
                        fontSize = 22.sp,
                        contentPadding = PaddingValues(horizontal = 28.dp, vertical = 10.dp),
                        modifier = Modifier.align(Alignment.CenterHorizontally)
                    )
                }
            }
        }
    }
}

@Composable
private fun SubstitutionColumn(
    title: String,
    players: List<PlayerUi>,
    color: Color,
    selectedId: Int?,
    onClick: (Int) -> Unit,
    modifier: Modifier = Modifier
) {
    Column(modifier, horizontalAlignment = Alignment.CenterHorizontally) {
        Text(text = title, fontSize = 20.sp, fontWeight = FontWeight.Bold)
        Spacer(Modifier.height(12.dp))
        FlowRow(
            maxItemsInEachRow = 3,
            horizontalArrangement = Arrangement.spacedBy(6.dp, Alignment.CenterHorizontally),
            verticalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            players.forEach { p ->
                PlayerChip(
                    number = p.number.toString(),
                    name = shortName(p.name),
                    color = color,
                    size = 56.dp,
                    width = 96.dp,
                    selected = selectedId == p.id,
                    onClick = { onClick(p.id) }
                )
            }
        }
    }
}

// ---------- Popup za potvrdu (kraj četvrtine, poništavanje) ----------

@Composable
private fun ConfirmDialog(
    message: String,
    sending: Boolean,
    errorText: String?,
    onConfirm: () -> Unit,
    onDismiss: () -> Unit
) {
    val c = LocalMatchPalette.current
    BackHandler(onBack = onDismiss)
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Color.Black.copy(alpha = 0.5f))
            .clickable(
                interactionSource = remember { MutableInteractionSource() },
                indication = null,
                onClick = onDismiss
            ),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(8.dp),
            color = c.panel,
            contentColor = c.text,
            modifier = Modifier
                .width(460.dp)
                .clickable(
                    interactionSource = remember { MutableInteractionSource() },
                    indication = null,
                    onClick = {}
                )
        ) {
            ProvideTextStyle(TextStyle(fontFamily = InterFamily)) {
                Column(
                    modifier = Modifier.padding(24.dp),
                    horizontalAlignment = Alignment.CenterHorizontally
                ) {
                    Text(
                        text = message,
                        fontSize = 24.sp,
                        fontWeight = FontWeight.Bold,
                        textAlign = TextAlign.Center
                    )
                    Spacer(Modifier.height(24.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(16.dp)) {
                        GrayButton(
                            text = stringResource(R.string.match_yes),
                            container = Color(0xFFA5D6A7),   // blaga zelena
                            onClick = onConfirm,
                            enabled = !sending,
                            border = BorderStroke(2.dp, c.line),
                            fontSize = 24.sp,
                            contentPadding = PaddingValues(horizontal = 32.dp, vertical = 12.dp)
                        )
                        GrayButton(
                            text = stringResource(R.string.match_no),
                            container = Color(0xFFEF9A9A),   // blaga crvena
                            onClick = onDismiss,
                            border = BorderStroke(2.dp, c.line),
                            fontSize = 24.sp,
                            contentPadding = PaddingValues(horizontal = 32.dp, vertical = 12.dp)
                        )
                    }
                    if (errorText != null) {
                        Text(
                            text = errorText,
                            color = Color(0xFFD32F2F),
                            fontSize = 16.sp,
                            fontWeight = FontWeight.Bold,
                            textAlign = TextAlign.Center,
                            modifier = Modifier.padding(top = 16.dp)
                        )
                    }
                }
            }
        }
    }
}

// Opis zadnjeg događaja za potvrdu poništavanja, npr. "koš 2 boda (#8)"
@Composable
private fun undoEventLabel(event: LastEventUi): String {
    val name = stringResource(
        when (event.type) {
            "score_1" -> R.string.match_event_score_1
            "score_2" -> R.string.match_event_score_2
            "score_3" -> R.string.match_event_score_3
            "foul_personal" -> R.string.match_event_foul_personal
            "foul_technical" -> R.string.match_event_foul_technical
            "foul_unsportsmanlike" -> R.string.match_event_foul_unsportsmanlike
            "foul_disqualifying" -> R.string.match_event_foul_disqualifying
            "timeout" -> R.string.match_event_timeout
            "HCC"->R.string.match_event_hcc
            "substitution" -> R.string.match_event_substitution
            "quarter_end" -> R.string.match_event_quarter_end
            else -> R.string.match_event_other
        }
    )
    return if (event.playerNumber != null) {
        stringResource(R.string.match_event_with_player, name, event.playerNumber)
    } else {
        name
    }
}

// Okrugli gumb sa simbolom poništavanja
@Composable
private fun UndoButton(
    enabled: Boolean,
    onClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    val c = LocalMatchPalette.current
    val alpha = if (enabled) 1f else 0.35f
    Box(
        modifier = modifier
            .size(52.dp)
            .clip(CircleShape)
            .background(c.buttonAlt.copy(alpha = alpha))
            .border(2.dp, c.line.copy(alpha = alpha), CircleShape)
            .clickable(enabled = enabled, onClick = onClick),
        contentAlignment = Alignment.Center
    ) {
        Icon(
            painter = painterResource(R.drawable.ic_undo),
            contentDescription = stringResource(R.string.match_undo),
            tint = c.buttonText.copy(alpha = alpha),
            modifier = Modifier.size(28.dp)
        )
    }
}

// ---------- Popup za izbor minute (timeout i HCC) ----------

@Composable
private fun MinuteDialog(
    title: String,
    color: Color,
    maxMinute: Int,
    sending: Boolean,
    errorText: String?,
    prompt: String,
    onPick: (Int) -> Unit,
    onDismiss: () -> Unit
) {
    val c = LocalMatchPalette.current
    BackHandler(onBack = onDismiss)
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Color.Black.copy(alpha = 0.5f))
            .clickable(
                interactionSource = remember { MutableInteractionSource() },
                indication = null,
                onClick = onDismiss
            ),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(8.dp),
            color = c.panel,
            contentColor = c.text,
            modifier = Modifier
                .width(640.dp)
                .clickable(
                    interactionSource = remember { MutableInteractionSource() },
                    indication = null,
                    onClick = {}
                )
        ) {
            ProvideTextStyle(TextStyle(fontFamily = InterFamily)) {
                Column(modifier = Modifier.padding(20.dp)) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(
                            text = title,
                            color = color,
                            fontSize = 24.sp,
                            fontWeight = FontWeight.Bold,
                            modifier = Modifier.weight(1f)
                        )
                        Text(
                            text = "✕",
                            fontSize = 28.sp,
                            modifier = Modifier
                                .clickable(onClick = onDismiss)
                                .padding(8.dp)
                        )
                    }
                    Spacer(Modifier.height(12.dp))
                    Text(
                        text = prompt,
                        fontSize = 20.sp,
                        fontWeight = FontWeight.Bold
                    )
                    Spacer(Modifier.height(16.dp))
                    // 10 gumba ne stane u jedan red, pa su minute u redovima po 5
                    (1..maxMinute).chunked(5).forEachIndexed { index, row ->
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(top = if (index == 0) 0.dp else 8.dp),
                            horizontalArrangement = Arrangement.spacedBy(8.dp, Alignment.CenterHorizontally)
                        ) {
                            row.forEach { minute ->
                                GrayButton(
                                    text = minute.toString(),
                                    onClick = { onPick(minute) },
                                    enabled = !sending,
                                    border = BorderStroke(2.dp, c.line),
                                    fontSize = 24.sp,
                                    contentPadding = PaddingValues(horizontal = 14.dp, vertical = 12.dp)
                                )
                            }
                        }
                    }
                    if (errorText != null) {
                        Text(
                            text = errorText,
                            color = Color(0xFFD32F2F),
                            fontSize = 16.sp,
                            fontWeight = FontWeight.Bold,
                            modifier = Modifier.padding(top = 16.dp)
                        )
                    }
                }
            }
        }
    }
}

// ---------- Popup za potvrdu završetka utakmice ----------

@Composable
private fun FinishMatchDialog(
    homeTeam: TeamUi,
    awayTeam: TeamUi,
    sending: Boolean,
    errorText: String?,
    onConfirm: () -> Unit,
    onDismiss: () -> Unit
) {
    val c = LocalMatchPalette.current
    BackHandler(onBack = onDismiss)
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Color.Black.copy(alpha = 0.5f))
            .clickable(
                interactionSource = remember { MutableInteractionSource() },
                indication = null,
                onClick = onDismiss
            ),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(8.dp),
            color = c.panel,
            contentColor = c.text,
            modifier = Modifier
                .width(460.dp)
                .clickable(
                    interactionSource = remember { MutableInteractionSource() },
                    indication = null,
                    onClick = {}
                )
        ) {
            ProvideTextStyle(TextStyle(fontFamily = InterFamily)) {
                Column(
                    modifier = Modifier.padding(24.dp),
                    horizontalAlignment = Alignment.CenterHorizontally
                ) {
                    Text(
                        text = stringResource(R.string.match_finish_confirm),
                        fontSize = 24.sp,
                        fontWeight = FontWeight.Bold,
                        textAlign = TextAlign.Center
                    )
                    Spacer(Modifier.height(16.dp))
                    listOf(homeTeam to c.home, awayTeam to c.away).forEach { (team, color) ->
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Text(
                                text = team.name,
                                color = color,
                                fontSize = 24.sp,
                                fontWeight = FontWeight.Bold,
                                maxLines = 2,
                                overflow = TextOverflow.Ellipsis,
                                modifier = Modifier
                                    .weight(1f)
                                    .padding(end = 12.dp)
                            )
                            Text(
                                text = team.score.toString(),
                                color = color,
                                fontSize = 36.sp,
                                fontWeight = FontWeight.Bold
                            )
                        }
                    }
                    Spacer(Modifier.height(24.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(16.dp)) {
                        GrayButton(
                            text = stringResource(R.string.match_yes),
                            container = Color(0xFFA5D6A7),
                            onClick = onConfirm,
                            enabled = !sending,
                            border = BorderStroke(2.dp, c.line),
                            fontSize = 24.sp,
                            contentPadding = PaddingValues(horizontal = 32.dp, vertical = 12.dp)
                        )
                        GrayButton(
                            text = stringResource(R.string.match_no),
                            container = Color(0xFFEF9A9A),
                            onClick = onDismiss,
                            border = BorderStroke(2.dp, c.line),
                            fontSize = 24.sp,
                            contentPadding = PaddingValues(horizontal = 32.dp, vertical = 12.dp)
                        )
                    }
                    if (errorText != null) {
                        Text(
                            text = errorText,
                            color = Color(0xFFD32F2F),
                            fontSize = 16.sp,
                            fontWeight = FontWeight.Bold,
                            textAlign = TextAlign.Center,
                            modifier = Modifier.padding(top = 16.dp)
                        )
                    }
                }
            }
        }
    }
}

// ---------- Teren ----------

@Composable
private fun CourtWithPlayers(
    state: MatchUiState,
    selectedPlayer: SelectedPlayer?,
    onPlayerClick: (TeamSide, Int) -> Unit,
    modifier: Modifier = Modifier
) {
    val c = LocalMatchPalette.current
    BoxWithConstraints(modifier) {
        Image(
            painter = painterResource(R.drawable.court),
            contentDescription = null,
            contentScale = ContentScale.FillBounds,
            alpha = c.courtAlpha,
            modifier = Modifier.fillMaxSize()
        )

        val playerSize = maxWidth * 0.085f
        val chipWidth = playerSize + 28.dp
        // igrač koji ulazi preuzima polje igrača koji izlazi, ostali ostaju na svojim poljima
        val homeSlotOf = remember { mutableMapOf<Int, Int>() }
        val awaySlotOf = remember { mutableMapOf<Int, Int>() }
        assignSlots(homeSlotOf, state.homeTeam.players).forEach { (slot, p) ->
            val (fx, fy) = homeSlots[slot]
            PlayerChip(
                number = p.number.toString(),
                name = shortName(p.name),
                color = c.home,
                size = playerSize,
                width = chipWidth,
                nameHighlight = true,
                selected = selectedPlayer == SelectedPlayer(TeamSide.Home, p.id),
                onClick = { onPlayerClick(TeamSide.Home, p.id) },
                modifier = Modifier.offset(
                    maxWidth * fx - chipWidth / 2,
                    maxHeight * fy - playerSize / 2
                )
            )
        }
        assignSlots(awaySlotOf, state.awayTeam.players).forEach { (slot, p) ->
            val (fx, fy) = awaySlots[slot]
            PlayerChip(
                number = p.number.toString(),
                name = shortName(p.name),
                color = c.away,
                size = playerSize,
                width = chipWidth,
                nameHighlight = true,
                selected = selectedPlayer == SelectedPlayer(TeamSide.Away, p.id),
                onClick = { onPlayerClick(TeamSide.Away, p.id) },
                modifier = Modifier.offset(
                    maxWidth * fx - chipWidth / 2,
                    maxHeight * fy - playerSize / 2
                )
            )
        }

        GrayButton(
            text = stringResource(R.string.match_swap_sides),
            fontSize = 20.sp,
            contentPadding = PaddingValues(horizontal = 22.dp, vertical = 8.dp),
            modifier = Modifier
                .align(Alignment.TopCenter)
                .padding(top = 8.dp)
        )
    }
}

// Dodjela polja na terenu (0-4) igračima koji su na terenu. Igrač koji je već na terenu
// zadržava svoje polje, a novi igrač dobiva slobodno (npr. ono igrača koji je izašao).
private fun assignSlots(slotOf: MutableMap<Int, Int>, players: List<PlayerUi>): List<Pair<Int, PlayerUi>> {
    val onCourt = players.filter { it.onCourt }.take(5)
    slotOf.keys.retainAll(onCourt.map { it.id }.toSet())
    val free = (0 until 5).filter { it !in slotOf.values }.toMutableList()
    onCourt.forEach { p ->
        if (p.id !in slotOf && free.isNotEmpty()) slotOf[p.id] = free.removeAt(0)
    }
    return onCourt.mapNotNull { p -> slotOf[p.id]?.let { it to p } }
}

// "Ivan Horvat" -> "I. Horvat"
private fun shortName(fullName: String): String {
    val parts = fullName.trim().split(" ")
    if (parts.size < 2) return fullName
    return "${parts.first().first()}. ${parts.drop(1).joinToString(" ")}"
}

@Composable
private fun PlayerChip(
    number: String,
    name: String?,
    color: Color,
    size: Dp,
    width: Dp,
    modifier: Modifier = Modifier,
    nameHighlight: Boolean = false,
    selected: Boolean = false,
    onClick: (() -> Unit)? = null
) {
    val c = LocalMatchPalette.current
    Column(
        modifier
            .width(width)
            .then(if (onClick != null) Modifier.clickable(onClick = onClick) else Modifier),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        PlayerCircle(number, color, size = size, selected = selected)
        if (name != null) {
            Text(
                text = name,
                color = if (nameHighlight) c.courtNameText else Color.Unspecified,
                fontSize = 13.sp,
                fontWeight = FontWeight.Bold,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
                textAlign = TextAlign.Center,
                modifier = Modifier
                    .padding(top = 2.dp)
                    .then(
                        if (nameHighlight) Modifier
                            .background(c.courtNameBackground, RoundedCornerShape(4.dp))
                            .padding(horizontal = 4.dp)
                        else Modifier
                    )
            )
        }
    }
}

@Composable
private fun PlayerCircle(
    label: String,
    color: Color,
    modifier: Modifier = Modifier,
    size: Dp = 60.dp,
    selected: Boolean = false
) {
    val c = LocalMatchPalette.current
    Box(
        modifier = modifier
            .size(size)
            .background(color, CircleShape)
            .border(
                if (selected) 5.dp else (size.value * c.circleBorderFactor).dp,
                if (selected) SelectedColor else c.circleBorder,
                CircleShape
            ),
        contentAlignment = Alignment.Center
    ) {
        Text(
            text = label,
            color = Color.White,
            fontWeight = FontWeight.Bold,
            fontSize = (size.value * 0.42f).sp
        )
    }
}

// ---------- Klupa i timski prekršaji ----------

@Composable
private fun BenchRow(
    state: MatchUiState,
    quarterLabel: String,
    onSubstitutionClick: (TeamSide) -> Unit,
    onCoachClick: (TeamSide, Int) -> Unit,
    onBenchPlayerClick: (TeamSide, Int) -> Unit
) {
    val c = LocalMatchPalette.current
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .height(IntrinsicSize.Min),
        horizontalArrangement = Arrangement.spacedBy(6.dp)
    ) {
        BenchPanel(
            state.homeTeam, c.home, quarterLabel, false,
            { onSubstitutionClick(TeamSide.Home) },
            Modifier.weight(1f).fillMaxHeight(),
            onCoachClick = { onCoachClick(TeamSide.Home, it) },
            onPlayerClick = { onBenchPlayerClick(TeamSide.Home, it) }
        )
        Box(
            Modifier
                .width(3.dp)
                .fillMaxHeight()
                .background(c.line)
        )
        BenchPanel(
            state.awayTeam, c.away, quarterLabel, true,
            { onSubstitutionClick(TeamSide.Away) },
            Modifier.weight(1f).fillMaxHeight(),
            onCoachClick = { onCoachClick(TeamSide.Away, it) },
            onPlayerClick = { onBenchPlayerClick(TeamSide.Away, it) }
        )
    }
}

@Composable
private fun BenchPanel(
    team: TeamUi,
    color: Color,
    quarterLabel: String,
    mirrored: Boolean,
    onSubstitutionClick: () -> Unit,
    modifier: Modifier = Modifier,
    onCoachClick: (Int) -> Unit = {},
    onPlayerClick: (Int) -> Unit = {}
) {
    val c = LocalMatchPalette.current
    val substitution = stringResource(R.string.match_substitution)
    val benchLabel = stringResource(R.string.match_bench, team.name)

    Column(modifier, horizontalAlignment = Alignment.CenterHorizontally) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .weight(1f)
                .background(c.panel)
                .padding(8.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.CenterVertically
            ) {
                if (mirrored) {
                    GrayButton("↕ $substitution", fontSize = 18.sp, onClick = onSubstitutionClick)
                    Text(
                        text = benchLabel,
                        fontWeight = FontWeight.Bold,
                        fontSize = 14.sp,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                        textAlign = TextAlign.End,
                        modifier = Modifier
                            .weight(1f)
                            .padding(start = 8.dp)
                    )
                } else {
                    Text(
                        text = benchLabel,
                        fontWeight = FontWeight.Bold,
                        fontSize = 14.sp,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                        modifier = Modifier
                            .weight(1f)
                            .padding(end = 8.dp)
                    )
                    GrayButton("$substitution ↕", fontSize = 18.sp, onClick = onSubstitutionClick)
                }
            }
            FlowRow(
                modifier = Modifier
                    .fillMaxWidth()
                    .heightIn(min = 176.dp),
                maxItemsInEachRow = 5,
                horizontalArrangement = Arrangement.spacedBy(6.dp, Alignment.CenterHorizontally),
                verticalArrangement = Arrangement.spacedBy(8.dp)
            )  {
                team.coaches.forEach { coach ->
                    PlayerChip(
                        number = coach.role,
                        name = coach.name?.let { shortName(it) }
                            ?: stringResource(
                                if (coach.role == "HC") R.string.match_head_coach
                                else R.string.match_assistant_coach
                            ),
                        color = if(coach.disqualified) Color.Gray else color,
                        size = 56.dp,
                        width = 64.dp,
                        onClick = if (coach.disqualified) null else { { onCoachClick(coach.id) } }
                    )
                }
                team.players.filter { !it.onCourt }.forEach { player ->
                    PlayerChip(
                        number = player.number.toString(),
                        name = shortName(player.name),
                        color = if (player.disqualified) Color.Gray else color,
                        size = 56.dp,
                        width = 64.dp,
                        onClick = if (player.disqualified) null else { { onPlayerClick(player.id) } }
                    )
                }
            }
        }
        Text(
            text = stringResource(R.string.match_team_fouls_title, quarterLabel),
            fontWeight = FontWeight.Bold,
            fontSize = 22.sp,
            modifier = Modifier.padding(top = 8.dp, bottom = 6.dp)
        )
        Row {
            (1..4).forEach { n ->
                SlotBox(
                    text = n.toString(),
                    crossed = n <= team.teamFoulsInQuarter,
                    width = 48.dp,
                    height = 40.dp,
                    fontSize = 22.sp
                )
            }
        }
        Box(
            modifier = Modifier.height(24.dp),
            contentAlignment = Alignment.Center
        ) {
            if (team.inBonus) {
                Text(
                    text = stringResource(R.string.match_bonus),
                    color = c.bonus,
                    fontWeight = FontWeight.Bold,
                    fontSize = 18.sp
                )
            }
        }
    }
}

// ---------- Desna strana ----------

@Composable
private fun SidePanel(
    state: MatchUiState,
    quarterLabel: String,
    sending: Boolean,
    onTimeoutClick: (TeamSide) -> Unit,
    onHccClick: (TeamSide) -> Unit,
    onRunningScoreClick: () -> Unit,
    onFinish: () -> Unit,
    onEndQuarter: () -> Unit,
    onStartNextQuarter: () -> Unit,
    modifier: Modifier = Modifier
) {
    val c = LocalMatchPalette.current
    val home = state.homeTeam
    val away = state.awayTeam
    // red timeouta (H1, H2 ili OT) u koji se trenutno upisuje
    val currentHalf = when {
        state.isOvertime || state.quarter > 4 -> "OT"
        state.quarter <= 2 -> "H1"
        else -> "H2"
    }

    Column(
        modifier = modifier,
        verticalArrangement = Arrangement.SpaceBetween,
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        // nazivi ekipa
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .background(c.names)
                .padding(vertical = 18.dp, horizontal = 8.dp),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            Text(
                home.name, color = c.home, fontSize = 32.sp, fontWeight = FontWeight.Bold,
                textAlign = TextAlign.Center, maxLines = 2, overflow = TextOverflow.Ellipsis
            )
            Text(stringResource(R.string.match_vs), fontSize = 30.sp, fontWeight = FontWeight.Bold)
            Text(
                away.name, color = c.away, fontSize = 32.sp, fontWeight = FontWeight.Bold,
                textAlign = TextAlign.Center, maxLines = 2, overflow = TextOverflow.Ellipsis
            )
        }

        // rezultat
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            Row(
                horizontalArrangement = Arrangement.spacedBy(14.dp),
                verticalAlignment = Alignment.CenterVertically
            ) {
                ScoreBox(home.score, c.home)
                Text(":", fontSize = 64.sp, fontWeight = FontWeight.Bold)
                ScoreBox(away.score, c.away)
            }
            GrayButton(
                text = stringResource(R.string.running_score_title),
                onClick = onRunningScoreClick,
                fontSize = 18.sp,
                modifier = Modifier.padding(top = 6.dp)
            )
        }

        // timeouti
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            Text(
                stringResource(R.string.match_timeouts_title), fontSize = 24.sp,
                fontWeight = FontWeight.Bold, modifier = Modifier.padding(bottom = 10.dp)
            )
            TwoSides(
                left = {
                    TimeoutLine("H1", 2, home.timeoutsUsedFirstHalf, home.timeoutMinutesFirstHalf, currentHalf) { onTimeoutClick(TeamSide.Home) }
                    TimeoutLine("H2", 3, home.timeoutsUsedSecondHalf, home.timeoutMinutesSecondHalf, currentHalf) { onTimeoutClick(TeamSide.Home) }
                    TimeoutLine("OT", 3, home.timeoutsUsedOvertime, home.timeoutMinutesOvertime, currentHalf) { onTimeoutClick(TeamSide.Home) }
                },
                right = {
                    TimeoutLine("H1", 2, away.timeoutsUsedFirstHalf, away.timeoutMinutesFirstHalf, currentHalf) { onTimeoutClick(TeamSide.Away) }
                    TimeoutLine("H2", 3, away.timeoutsUsedSecondHalf, away.timeoutMinutesSecondHalf, currentHalf) { onTimeoutClick(TeamSide.Away) }
                    TimeoutLine("OT", 3, away.timeoutsUsedOvertime, away.timeoutMinutesOvertime, currentHalf) { onTimeoutClick(TeamSide.Away) }
                }
            )
        }

        // head coach's challenge
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            Text(
                stringResource(R.string.match_hcc_title), fontSize = 24.sp,
                fontWeight = FontWeight.Bold, modifier = Modifier.padding(bottom = 10.dp)
            )
            TwoSides(
                left = { HccLine(home.hccUsed) { onHccClick(TeamSide.Home) } },
                right = { HccLine(away.hccUsed) { onHccClick(TeamSide.Away) } }
            )
        }

        // četvrtina
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            // prije ostalih uvjeta: završena utakmica nema ni četvrtinu ni produžetak za početi
            if (state.isFinished) {
                Text(
                    text = stringResource(R.string.match_finished),
                    fontSize = 30.sp,
                    fontWeight = FontWeight.Bold,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.padding(bottom = 10.dp)
                )
                Text(
                    text = stringResource(R.string.match_final_score, home.score, away.score),
                    fontSize = 22.sp,
                    fontWeight = FontWeight.Bold,
                    textAlign = TextAlign.Center
                )
            } else if (state.quarterOpen) {
                Text(
                    text = stringResource(R.string.match_current_quarter, quarterLabel),
                    fontSize = 30.sp,
                    fontWeight = FontWeight.Bold,
                    modifier = Modifier.padding(bottom = 10.dp)
                )
                GrayButton(
                    text = stringResource(R.string.match_end_quarter),
                    container = c.buttonAlt,
                    fontSize = 22.sp,
                    contentPadding = PaddingValues(horizontal = 26.dp, vertical = 10.dp),
                    enabled = !sending,
                    onClick = onEndQuarter
                )
            } else {
                Text(
                    text = stringResource(R.string.match_quarter_ended, quarterLabel),
                    fontSize = 30.sp,
                    fontWeight = FontWeight.Bold,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.padding(bottom = 10.dp)
                )
                if (state.canFinish) {
                    Text(
                        text = stringResource(R.string.match_can_finish),
                        fontSize = 20.sp,
                        textAlign = TextAlign.Center
                    )
                    GrayButton(
                        text = stringResource(R.string.match_finish),
                        modifier = Modifier.padding(top = 10.dp),
                        container = c.buttonAlt,
                        fontSize = 22.sp,
                        contentPadding = PaddingValues(horizontal = 26.dp, vertical = 10.dp),
                        enabled = !sending,
                        onClick = onFinish
                    )
                } else {
                    // blago pulsiranje i narančasta boja, da se ne zaboravi započeti sljedeću četvrtinu
                    val pulse by rememberInfiniteTransition(label = "startQuarterPulse").animateFloat(
                        initialValue = 1f,
                        targetValue = 1.07f,
                        animationSpec = infiniteRepeatable(tween(800), RepeatMode.Reverse),
                        label = "startQuarterScale"
                    )
                    GrayButton(
                        text = if (state.quarter >= 4) {
                            stringResource(R.string.match_start_overtime)
                        } else {
                            stringResource(R.string.match_start_quarter, state.quarter + 1)
                        },
                        modifier = Modifier.graphicsLayer { scaleX = pulse; scaleY = pulse },
                        container = Color(0xFFFFB74D),
                        fontSize = 22.sp,
                        contentPadding = PaddingValues(horizontal = 26.dp, vertical = 10.dp),
                        onClick = onStartNextQuarter
                    )
                }
            }
        }
    }
}

@Composable
private fun ScoreBox(score: Int, color: Color) {
    val c = LocalMatchPalette.current
    Box(
        modifier = Modifier
            .size(width = 100.dp, height = 96.dp)
            .background(c.panel),
        contentAlignment = Alignment.Center
    ) {
        Text(score.toString(), color = color, fontSize = 56.sp, fontWeight = FontWeight.Bold)
    }
}

@Composable
private fun TwoSides(
    left: @Composable ColumnScope.() -> Unit,
    right: @Composable ColumnScope.() -> Unit
) {
    val c = LocalMatchPalette.current
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .height(IntrinsicSize.Min)
    ) {
        Column(
            modifier = Modifier.weight(1f),
            verticalArrangement = Arrangement.spacedBy(6.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            content = left
        )
        // okomita crta s "nogom" na dnu (T oblik)
        Column(
            modifier = Modifier.fillMaxHeight(),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            Box(
                Modifier
                    .width(3.dp)
                    .weight(1f)
                    .background(c.line)
            )
            Box(
                Modifier
                    .width(48.dp)
                    .height(3.dp)
                    .background(c.line)
            )
        }
        Column(
            modifier = Modifier.weight(1f),
            verticalArrangement = Arrangement.spacedBy(6.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            content = right
        )
    }
}

// Slobodno polje u redu trenutnog poluvremena je gumb za novi timeout.
@Composable
private fun TimeoutLine(
    label: String,
    slots: Int,
    used: Int,
    minutes: List<Int?>,
    currentHalf: String,
    onFreeSlotClick: () -> Unit
) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Text(label, fontWeight = FontWeight.Bold, fontSize = 22.sp, modifier = Modifier.width(38.dp))
        repeat(slots) { i ->
            val free = i >= used
            SlotBox(
                // iskorišteni timeout prikazuje minutu, a ✕ samo ako minuta nije poznata
                text = if (free) "⊕" else (minutes.getOrNull(i)?.toString() ?: "✕"),
                modifier = if (free && label == currentHalf) Modifier.clickable(onClick = onFreeSlotClick) else Modifier,
                width = 36.dp,
                height = 36.dp,
                fontSize = 20.sp
            )
        }
    }
}

@Composable
private fun HccLine(used: List<String>, onFreeSlotClick: () -> Unit) {
    val first = used.firstOrNull()
    Row(verticalAlignment = Alignment.CenterVertically) {
        Text(
            stringResource(R.string.match_hcc_short), fontWeight = FontWeight.Bold, fontSize = 22.sp,
            modifier = Modifier.padding(end = 6.dp)
        )
        if (first == null) {
            repeat(2) {
                SlotBox(
                    text = "⊕",
                    modifier = Modifier.clickable(onClick = onFreeSlotClick),
                    width = 36.dp,
                    height = 36.dp,
                    fontSize = 20.sp
                )
            }
        } else {
            // npr. "Q1 7" -> dva polja: "Q1" i "7"
            first.split(" ").forEach {
                SlotBox(text = it, width = 40.dp, height = 36.dp, fontSize = 20.sp)
            }
        }
    }
}

// ---------- Zajedničke sitnice ----------

@Composable
private fun SlotBox(
    text: String,
    modifier: Modifier = Modifier,
    crossed: Boolean = false,
    width: Dp = 34.dp,
    height: Dp = 30.dp,
    fontSize: TextUnit = 14.sp
) {
    val c = LocalMatchPalette.current
    Box(
        modifier = modifier
            .size(width = width, height = height)
            .background(c.slotBackground)
            .border(1.dp, c.slotBorder),
        contentAlignment = Alignment.Center
    ) {
        Text(text, fontSize = fontSize, fontWeight = FontWeight.Bold)
        if (crossed) {
            Canvas(Modifier.fillMaxSize()) {
                drawLine(c.cross, Offset(0f, 0f), Offset(size.width, size.height), 2.dp.toPx())
                drawLine(c.cross, Offset(size.width, 0f), Offset(0f, size.height), 2.dp.toPx())
            }
        }
    }
}

// Gumbi bez zadanog onClick-a su za sada samo izgled
@Composable
private fun GrayButton(
    text: String,
    modifier: Modifier = Modifier,
    container: Color? = null,
    fontSize: TextUnit = 16.sp,
    contentPadding: PaddingValues = PaddingValues(horizontal = 14.dp, vertical = 6.dp),
    onClick: () -> Unit = {},
    enabled: Boolean = true,
    border: BorderStroke? = null
) {
    val c = LocalMatchPalette.current
    val base = container ?: c.button
    Button(
        onClick = onClick,
        enabled = enabled,
        modifier = modifier,
        border = border,
        shape = RoundedCornerShape(8.dp),
        colors = ButtonDefaults.buttonColors(
            containerColor = base,
            contentColor = c.buttonText,
            disabledContainerColor = base.copy(alpha = 0.35f),
            disabledContentColor = c.buttonText.copy(alpha = 0.5f)
        ),
        contentPadding = contentPadding
    ) {
        Text(
            text = text,
            fontWeight = FontWeight.Bold,
            fontSize = fontSize,
            textAlign = TextAlign.Center
        )
    }
}

// ---------- Pregledi svijetle i tamne teme ----------

@Preview(name = "Svijetla", widthDp = 1280, heightDp = 800)
@Composable
private fun PreviewLight() {
    MaterialTheme { MatchContent(previewMatchState, palette = LightPalette) }
}

@Preview(name = "Tamna", widthDp = 1280, heightDp = 800)
@Composable
private fun PreviewDark() {
    MaterialTheme { MatchContent(previewMatchState, palette = DarkPalette) }
}