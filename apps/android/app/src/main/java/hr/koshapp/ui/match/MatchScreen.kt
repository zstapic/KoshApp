package hr.koshapp.ui.match

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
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
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ProvideTextStyle
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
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
private val InterFamily = FontFamily(
    Font(R.font.inter, FontWeight.Normal,
        variationSettings = FontVariation.Settings(FontWeight.Normal, FontStyle.Normal)),
    Font(R.font.inter, FontWeight.Medium,
        variationSettings = FontVariation.Settings(FontWeight.Medium, FontStyle.Normal)),
    Font(R.font.inter, FontWeight.Bold,
        variationSettings = FontVariation.Settings(FontWeight.Bold, FontStyle.Normal))
)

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
    palette: MatchPalette = LightPalette
) {
    val quarterLabel = if (state.isOvertime) "OT" else "Q${state.quarter}"
    CompositionLocalProvider(LocalMatchPalette provides palette) {
        Surface(
            modifier = modifier.fillMaxSize(),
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
                        CourtWithPlayers(state, Modifier.weight(1f).fillMaxWidth())
                        BenchRow(state, quarterLabel)
                    }
                    SidePanel(
                        state = state,
                        quarterLabel = quarterLabel,
                        modifier = Modifier
                            .weight(0.32f)
                            .fillMaxHeight()
                    )
                }
            }
        }
    }
}

// ---------- Teren ----------

@Composable
private fun CourtWithPlayers(state: MatchUiState, modifier: Modifier = Modifier) {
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
        state.homeTeam.players.filter { it.onCourt }.take(5).forEachIndexed { i, p ->
            val (fx, fy) = homeSlots[i]
            PlayerChip(
                number = p.number.toString(),
                name = shortName(p.name),
                color = c.home,
                size = playerSize,
                width = chipWidth,
                nameHighlight = true,
                modifier = Modifier.offset(
                    maxWidth * fx - chipWidth / 2,
                    maxHeight * fy - playerSize / 2
                )
            )
        }
        state.awayTeam.players.filter { it.onCourt }.take(5).forEachIndexed { i, p ->
            val (fx, fy) = awaySlots[i]
            PlayerChip(
                number = p.number.toString(),
                name = shortName(p.name),
                color = c.away,
                size = playerSize,
                width = chipWidth,
                nameHighlight = true,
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
    nameHighlight: Boolean = false
) {
    val c = LocalMatchPalette.current
    Column(modifier.width(width), horizontalAlignment = Alignment.CenterHorizontally) {
        PlayerCircle(number, color, size = size)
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
    size: Dp = 60.dp
) {
    val c = LocalMatchPalette.current
    Box(
        modifier = modifier
            .size(size)
            .background(color, CircleShape)
            .border((size.value * c.circleBorderFactor).dp, c.circleBorder, CircleShape),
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
private fun BenchRow(state: MatchUiState, quarterLabel: String) {
    val c = LocalMatchPalette.current
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .height(IntrinsicSize.Min),
        horizontalArrangement = Arrangement.spacedBy(6.dp)
    ) {
        BenchPanel(state.homeTeam, c.home, quarterLabel, false, Modifier.weight(1f).fillMaxHeight())
        Box(
            Modifier
                .width(3.dp)
                .fillMaxHeight()
                .background(c.line)
        )
        BenchPanel(state.awayTeam, c.away, quarterLabel, true, Modifier.weight(1f).fillMaxHeight())
    }
}

@Composable
private fun BenchPanel(
    team: TeamUi,
    color: Color,
    quarterLabel: String,
    mirrored: Boolean,
    modifier: Modifier = Modifier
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
                    GrayButton("↕ $substitution", fontSize = 18.sp)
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
                    GrayButton("$substitution ↕", fontSize = 18.sp)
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
                        color = color,
                        size = 56.dp,
                        width = 64.dp
                    )
                }
                team.players.filter { !it.onCourt }.forEach {
                    PlayerChip(
                        number = it.number.toString(),
                        name = shortName(it.name),
                        color = if (it.disqualified) Color.Gray else color,
                        size = 56.dp,
                        width = 64.dp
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
private fun SidePanel(state: MatchUiState, quarterLabel: String, modifier: Modifier = Modifier) {
    val c = LocalMatchPalette.current
    val home = state.homeTeam
    val away = state.awayTeam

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
        Row(
            horizontalArrangement = Arrangement.spacedBy(14.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            ScoreBox(home.score, c.home)
            Text(":", fontSize = 64.sp, fontWeight = FontWeight.Bold)
            ScoreBox(away.score, c.away)
        }

        // timeouti
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            Text(
                stringResource(R.string.match_timeouts_title), fontSize = 24.sp,
                fontWeight = FontWeight.Bold, modifier = Modifier.padding(bottom = 10.dp)
            )
            TwoSides(
                left = {
                    TimeoutLine("H1", 2, home.timeoutsUsedFirstHalf)
                    TimeoutLine("H2", 3, home.timeoutsUsedSecondHalf)
                    TimeoutLine("OT", 3, home.timeoutsUsedOvertime)
                },
                right = {
                    TimeoutLine("H1", 2, away.timeoutsUsedFirstHalf)
                    TimeoutLine("H2", 3, away.timeoutsUsedSecondHalf)
                    TimeoutLine("OT", 3, away.timeoutsUsedOvertime)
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
                left = { HccLine(home.hccUsed) },
                right = { HccLine(away.hccUsed) }
            )
        }

        // četvrtina
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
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
                contentPadding = PaddingValues(horizontal = 26.dp, vertical = 10.dp)
            )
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

@Composable
private fun TimeoutLine(label: String, slots: Int, used: Int) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Text(label, fontWeight = FontWeight.Bold, fontSize = 22.sp, modifier = Modifier.width(38.dp))
        repeat(slots) { i ->
            SlotBox(
                text = if (i < used) "✕" else "⊕",
                width = 36.dp,
                height = 36.dp,
                fontSize = 20.sp
            )
        }
    }
}

@Composable
private fun HccLine(used: List<String>) {
    val first = used.firstOrNull()
    Row(verticalAlignment = Alignment.CenterVertically) {
        Text(
            stringResource(R.string.match_hcc_short), fontWeight = FontWeight.Bold, fontSize = 22.sp,
            modifier = Modifier.padding(end = 6.dp)
        )
        if (first == null) {
            repeat(2) { SlotBox(text = "⊕", width = 36.dp, height = 36.dp, fontSize = 20.sp) }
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

// Gumb je za sada samo izgled
@Composable
private fun GrayButton(
    text: String,
    modifier: Modifier = Modifier,
    container: Color? = null,
    fontSize: TextUnit = 16.sp,
    contentPadding: PaddingValues = PaddingValues(horizontal = 14.dp, vertical = 6.dp)
) {
    val c = LocalMatchPalette.current
    Button(
        onClick = {},
        modifier = modifier,
        shape = RoundedCornerShape(8.dp),
        colors = ButtonDefaults.buttonColors(
            containerColor = container ?: c.button,
            contentColor = c.buttonText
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

