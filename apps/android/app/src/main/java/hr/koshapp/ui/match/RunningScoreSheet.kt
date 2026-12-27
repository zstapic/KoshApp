package hr.koshapp.ui.match

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ProvideTextStyle
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.draw.drawWithContent
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.tooling.preview.Preview
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import hr.koshapp.R

private val RowHeight = 34.dp
private val BlockGap = 20.dp
private val MinCellWidth = 48.dp

// Koliko redova ostaje vidljivo iznad zadnjeg koša pri otvaranju
private const val ROWS_ABOVE_LAST = 6

// ---------- Zapisnik: tijek rezultata ----------

@Composable
fun RunningScoreSheet(
    state: MatchUiState,
    onDismiss: () -> Unit
) {
    val c = LocalMatchPalette.current
    val table = remember(state.baskets, state.quarterScores) {
        buildRunningScoreTable(state.baskets, state.quarterScores)
    }
    // Običan sloj preko ekrana, kao i ostali popupi na ekranu utakmice.
    BackHandler(onBack = onDismiss)
    Box(
        modifier = Modifier
            .fillMaxSize()
            .background(Color.Black.copy(alpha = 0.5f))
            .clickable(
                interactionSource = remember { MutableInteractionSource() },
                indication = null,
                onClick = onDismiss
            )
            .padding(24.dp),
        contentAlignment = Alignment.Center
    ) {
        Surface(
            shape = RoundedCornerShape(8.dp),
            color = c.panel,
            contentColor = c.text,
            // dodir na sam zapisnik ne smije ga zatvoriti
            modifier = Modifier
                .fillMaxSize()
                .clickable(
                    interactionSource = remember { MutableInteractionSource() },
                    indication = null,
                    onClick = {}
                )
        ) {
            ProvideTextStyle(TextStyle(fontFamily = InterFamily)) {
                Column(modifier = Modifier.padding(20.dp)) {
                    SheetHeader(state.homeTeam.name, state.awayTeam.name, table, onDismiss)
                    Spacer(Modifier.height(12.dp))
                    QuarterScores(table.quarters)
                    if (table.lastTotal == null) {
                        Text(
                            text = stringResource(R.string.running_score_empty),
                            fontSize = 16.sp,
                            textAlign = TextAlign.Center,
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(top = 12.dp)
                        )
                    }
                    Spacer(Modifier.height(12.dp))
                    ScoreTable(table, Modifier.weight(1f).fillMaxWidth())
                }
            }
        }
    }
}

// Naslov, nazivi ekipa i ukupni rezultat
@Composable
private fun SheetHeader(
    homeName: String,
    awayName: String,
    table: RunningScoreTable,
    onDismiss: () -> Unit
) {
    val c = LocalMatchPalette.current
    Row(verticalAlignment = Alignment.CenterVertically) {
        Text(
            text = stringResource(R.string.running_score_title),
            fontSize = 24.sp,
            fontWeight = FontWeight.Bold
        )
        Text(
            text = homeName,
            color = c.home,
            fontSize = 24.sp,
            fontWeight = FontWeight.Bold,
            textAlign = TextAlign.End,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
            modifier = Modifier
                .weight(1f)
                .padding(horizontal = 16.dp)
        )
        Text(table.homeTotal.toString(), color = c.home, fontSize = 40.sp, fontWeight = FontWeight.Bold)
        Text(
            text = ":",
            fontSize = 40.sp,
            fontWeight = FontWeight.Bold,
            modifier = Modifier.padding(horizontal = 10.dp)
        )
        Text(table.awayTotal.toString(), color = c.away, fontSize = 40.sp, fontWeight = FontWeight.Bold)
        Text(
            text = awayName,
            color = c.away,
            fontSize = 24.sp,
            fontWeight = FontWeight.Bold,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
            modifier = Modifier
                .weight(1f)
                .padding(horizontal = 16.dp)
        )
        Text(
            text = "✕",
            fontSize = 28.sp,
            modifier = Modifier
                .clickable(onClick = onDismiss)
                .padding(8.dp)
        )
    }
}

// Q1–Q4 su uvijek prikazane, a produžeci samo ako ih ima
@Composable
private fun QuarterScores(quarters: List<QuarterScoreUi>) {
    val c = LocalMatchPalette.current
    val lastQuarter = maxOf(4, quarters.lastOrNull()?.quarter ?: 0)
    Row(
        modifier = Modifier
            .fillMaxWidth()
            .horizontalScroll(rememberScrollState()),
        horizontalArrangement = Arrangement.spacedBy(8.dp, Alignment.CenterHorizontally)
    ) {
        (1..lastQuarter).forEach { number ->
            val score = quarters.firstOrNull { it.quarter == number }
            Row(
                modifier = Modifier
                    .background(c.slotBackground)
                    .border(1.dp, c.slotBorder)
                    .padding(horizontal = 12.dp, vertical = 6.dp),
                horizontalArrangement = Arrangement.spacedBy(10.dp)
            ) {
                Text(
                    text = if (number <= 4) "Q$number" else "OT${number - 4}",
                    fontSize = 18.sp,
                    fontWeight = FontWeight.Bold
                )
                Text(
                    text = if (score != null) "${score.home} : ${score.away}" else "–",
                    fontSize = 18.sp
                )
            }
        }
    }
}

// Blokovi po 40 redova jedan do drugog. Zaglavlje stupaca ostaje vidljivo pri okomitom pomicanju.
@Composable
private fun ScoreTable(table: RunningScoreTable, modifier: Modifier = Modifier) {
    BoxWithConstraints(modifier) {
        // četiri bloka popune širinu ekrana; na užem ekranu ili s više blokova tablica se pomiče vodoravno
        val cellWidth = ((maxWidth - BlockGap * 3) / 16).coerceAtLeast(MinCellWidth)
        val blockWidth = cellWidth * 4
        val blockCount = table.blocks.size
        val tableWidth = blockWidth * blockCount + BlockGap * (blockCount - 1)

        // Početni položaj je zadnji koš
        val lastIndex = (table.lastTotal ?: 1) - 1
        val listState = rememberLazyListState(
            initialFirstVisibleItemIndex = (lastIndex % ROWS_PER_BLOCK - ROWS_ABOVE_LAST).coerceAtLeast(0)
        )
        val initialX = with(LocalDensity.current) {
            ((blockWidth + BlockGap) * (lastIndex / ROWS_PER_BLOCK)).roundToPx()
        }

        Column(Modifier.horizontalScroll(rememberScrollState(initialX))) {
            Row(horizontalArrangement = Arrangement.spacedBy(BlockGap)) {
                repeat(blockCount) { BlockHeader(cellWidth) }
            }
            LazyColumn(
                state = listState,
                modifier = Modifier
                    .width(tableWidth)
                    .weight(1f)
            ) {
                items(ROWS_PER_BLOCK) { index ->
                    Row(horizontalArrangement = Arrangement.spacedBy(BlockGap)) {
                        table.blocks.forEach { block -> ScoreTableRow(block[index], cellWidth) }
                    }
                }
            }
        }
    }
}

@Composable
private fun BlockHeader(cellWidth: Dp) {
    val c = LocalMatchPalette.current
    Row(Modifier.background(c.names)) {
        HeaderCell(stringResource(R.string.running_score_jersey), c.home, cellWidth)
        HeaderCell(stringResource(R.string.running_score_home), c.home, cellWidth)
        HeaderCell(stringResource(R.string.running_score_away), c.away, cellWidth)
        HeaderCell(stringResource(R.string.running_score_jersey), c.away, cellWidth)
    }
}

@Composable
private fun HeaderCell(text: String, color: Color, width: Dp) {
    Text(
        text = text,
        color = color,
        fontSize = 14.sp,
        fontWeight = FontWeight.Bold,
        textAlign = TextAlign.Center,
        maxLines = 1,
        modifier = Modifier
            .width(width)
            .padding(vertical = 6.dp)
    )
}

// dres domaćina | bodovi domaćina | bodovi gosta | dres gosta
@Composable
private fun ScoreTableRow(row: ScoreRow, cellWidth: Dp) {
    val c = LocalMatchPalette.current
    Row {
        JerseyCell(row.home, c.home, cellWidth)
        TotalCell(row.total, row.home, c.home, cellWidth)
        TotalCell(row.total, row.away, c.away, cellWidth)
        JerseyCell(row.away, c.away, cellWidth)
    }
}

// Broj dresa strijelca; zaokružen kod trice
@Composable
private fun JerseyCell(cell: ScoreCell, color: Color, width: Dp) {
    val basket = cell.basket
    TableCell(
        width = width,
        quarterEnd = cell.quarterEnd,
        modifier = if (basket?.points == 3) {
            Modifier.drawBehind { drawCircle(color, 13.dp.toPx(), style = Stroke(2.dp.toPx())) }
        } else Modifier
    ) {
        if (basket != null) {
            Text(basket.jerseyNumber?.toString() ?: "–", fontSize = 14.sp, fontWeight = FontWeight.Bold)
        }
    }
}

// Ukupni zbroj: 1 bod = puni kružić, 2 i 3 boda = kosa crta, kraj četvrtine = podebljani krug
@Composable
private fun TotalCell(total: Int, cell: ScoreCell, color: Color, width: Dp) {
    val c = LocalMatchPalette.current
    val points = cell.basket?.points
    TableCell(
        width = width,
        quarterEnd = cell.quarterEnd,
        modifier = Modifier.drawWithContent {
            if (points == 1) drawCircle(color, 12.dp.toPx())
            drawContent()
            if (points == 2 || points == 3) {
                val dx = 9.dp.toPx()
                val dy = 11.dp.toPx()
                drawLine(
                    color,
                    Offset(center.x - dx, center.y + dy),
                    Offset(center.x + dx, center.y - dy),
                    2.5.dp.toPx()
                )
            }
            if (cell.quarterEnd) drawCircle(c.text, 13.5.dp.toPx(), style = Stroke(3.dp.toPx()))
        }
    ) {
        Text(
            text = total.toString(),
            color = if (points == 1) Color.White else c.text,
            fontSize = 13.sp,
            fontWeight = if (points != null) FontWeight.Bold else FontWeight.Normal
        )
    }
}

// Polje tablice; na kraju četvrtine ima debelu crtu ispod
@Composable
private fun TableCell(
    width: Dp,
    quarterEnd: Boolean,
    modifier: Modifier = Modifier,
    content: @Composable () -> Unit
) {
    val c = LocalMatchPalette.current
    Box(
        modifier = Modifier
            .size(width, RowHeight)
            .background(c.slotBackground)
            .border(0.5.dp, c.slotBorder.copy(alpha = 0.5f))
            .drawWithContent {
                drawContent()
                if (quarterEnd) {
                    val stroke = 3.dp.toPx()
                    val y = size.height - stroke / 2
                    drawLine(c.text, Offset(0f, y), Offset(size.width, y), stroke)
                }
            }
            .then(modifier),
        contentAlignment = Alignment.Center
    ) { content() }
}

// ---------- Pregledi svijetle i tamne teme ----------

// Izmišljena utakmica s produžetkom, dovoljno duga da se vide svi blokovi
private val previewSheetState: MatchUiState = run {
    var home = 0
    var away = 0
    val jerseys = listOf(4, 10, 35, 77, 6)
    val points = listOf(2, 3, 1, 2, 2, 1, 3)
    val baskets = (0 until 90).map { i ->
        val side = if (i % 5 in listOf(0, 2, 3)) TeamSide.Home else TeamSide.Away
        val p = points[i % points.size]
        if (side == TeamSide.Home) home += p else away += p
        BasketUi(i + 1, side, if (i == 88) null else jerseys[i % 4 + i % 2], p, home, away, quarter = i / 18 + 1)
    }
    val quarters = baskets.groupBy { it.quarter }.map { (quarter, list) ->
        QuarterScoreUi(
            quarter = quarter,
            home = list.filter { it.side == TeamSide.Home }.sumOf { it.points },
            away = list.filter { it.side == TeamSide.Away }.sumOf { it.points },
            isFinished = quarter < 5
        )
    }
    previewMatchState.copy(quarter = 5, isOvertime = true, quarterScores = quarters, baskets = baskets)
}

@Composable
private fun PreviewSheet(state: MatchUiState, palette: MatchPalette) {
    MaterialTheme {
        CompositionLocalProvider(LocalMatchPalette provides palette) {
            RunningScoreSheet(state, onDismiss = {})
        }
    }
}

@Preview(name = "Zapisnik svijetla", widthDp = 1280, heightDp = 800)
@Composable
private fun PreviewSheetLight() = PreviewSheet(previewSheetState, LightPalette)

@Preview(name = "Zapisnik tamna", widthDp = 1280, heightDp = 800)
@Composable
private fun PreviewSheetDark() = PreviewSheet(previewSheetState, DarkPalette)

@Preview(name = "Zapisnik prazan", widthDp = 1280, heightDp = 800)
@Composable
private fun PreviewSheetEmpty() = PreviewSheet(previewMatchState, LightPalette)
