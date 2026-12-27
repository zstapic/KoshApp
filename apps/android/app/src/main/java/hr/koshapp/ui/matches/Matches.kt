package hr.koshapp.ui.matches

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.rememberPagerState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicText
import androidx.compose.foundation.text.TextAutoSize
import androidx.compose.material.ripple.RippleAlpha
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.LocalRippleConfiguration
import androidx.compose.material3.RippleConfiguration
import androidx.compose.material3.Text
import androidx.compose.material3.ripple
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.tooling.preview.Preview
import androidx.compose.ui.unit.TextUnit
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.em
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewmodel.compose.viewModel
import hr.koshapp.R
import kotlinx.coroutines.launch


private val CardColor = Color(0xFFFB923C)
private val CardMutedText = Color(0xFF545353)
private val SelectedIndicator = Color(0xFFFB923C)

@Composable
fun MatchesScreen(
    onPlayedClick: (Int) -> Unit,
    onUpcomingClick: (Int) -> Unit,
    viewModel: MatchesViewModel = viewModel(factory = MatchesViewModel.Factory),
    modifier: Modifier = Modifier
) {
    val state by viewModel.uiState.collectAsStateWithLifecycle()
    LaunchedEffect(Unit) { viewModel.refresh() }
    MatchesContent(
        state = state,
        onPlayedClick = onPlayedClick,
        onUpcomingClick = onUpcomingClick,
        onRetryUpcoming = viewModel::loadUpcoming,
        onRetryPlayed = viewModel::loadPlayed,
        modifier = modifier
    )
}

@Composable
fun MatchesContent(
    state: MatchesUiState,
    onPlayedClick: (Int) -> Unit,
    onUpcomingClick: (Int) -> Unit,
    onRetryUpcoming: () -> Unit,
    onRetryPlayed: () -> Unit,
    modifier: Modifier = Modifier
) {
    val titles = listOf( stringResource(R.string.nadolazece_utakmice), stringResource(R.string.odigrane_utakmice))
    val pagerState = rememberPagerState(initialPage = 0, pageCount = { titles.size })
    val scope = rememberCoroutineScope()

    Column(
        modifier = modifier
            .fillMaxSize()
            .background(Color.White)
            .statusBarsPadding()
            .navigationBarsPadding()
            .padding(start = 75.dp, end = 75.dp, top = 15.dp, bottom = 15.dp)
    ) {
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.spacedBy(48.dp),
            verticalAlignment = Alignment.Bottom
        ) {
            titles.forEachIndexed { index, title ->
                MatchTab(
                    title = title,
                    selected = pagerState.currentPage == index,
                    onClick = { scope.launch { pagerState.animateScrollToPage(index) } },
                    modifier = Modifier.weight(1f)
                )
            }
        }

        HorizontalPager(
            state = pagerState,
            modifier = Modifier.weight(1f)
        ) { page ->
            if (page == 0) {
                MatchesTabContent(
                    tab = state.upcoming,
                    onClick = onUpcomingClick,
                    emptyText = stringResource(R.string.nadolazecih_nema),
                    onRetry = onRetryUpcoming
                )
            } else {
                MatchesTabContent(
                    tab = state.played,
                    onClick = onPlayedClick,
                    emptyText = stringResource(R.string.odigranih_nema),
                    onRetry = onRetryPlayed
                )
            }
        }
    }
}

@Composable
private fun MatchesTabContent(
    tab: MatchesTabState,
    emptyText: String,
    onClick: (Int) -> Unit,
    onRetry: () -> Unit
) {
    when {
        tab.isLoading -> CenteredBox {
            CircularProgressIndicator(color = SelectedIndicator)
        }

        tab.error != null -> CenteredBox {
            Column(horizontalAlignment = Alignment.CenterHorizontally) {
                Text(text = tab.error, fontSize = 25.sp, textAlign = TextAlign.Center)
                Spacer(Modifier.height(16.dp))
                Button(onClick = onRetry) { Text(stringResource(R.string.pokusaj_ponovo), fontSize = 20.sp) }
            }
        }

        tab.matches.isEmpty() -> CenteredBox {
            Text(text = emptyText, fontSize = 25.sp, textAlign = TextAlign.Center)
        }

        else -> MatchList(tab.matches, onClick)
    }
}

@Composable
private fun CenteredBox(content: @Composable () -> Unit) {
    Box(
        modifier = Modifier.fillMaxSize(),
        contentAlignment = Alignment.Center
    ) { content() }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun MatchTab(
    title: String,
    selected: Boolean,
    onClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    val pressOnlyRipple = RippleConfiguration(
        rippleAlpha = RippleAlpha(
            draggedAlpha = 0f,
            focusedAlpha = 0f,
            hoveredAlpha = 0f,
            pressedAlpha = 0.12f
        )
    )

    CompositionLocalProvider(LocalRippleConfiguration provides pressOnlyRipple) {
        Column(
            modifier = modifier.clickable(
                interactionSource = remember { MutableInteractionSource() },
                indication = ripple(),
                onClick = onClick
            ),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            FittingText(
                text = title,
                maxSize = 30.sp,
                color = Color.Black,
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(vertical = 12.dp)
            )
            HorizontalDivider(
                thickness = if (selected) 3.dp else 1.dp,
                color = if (selected) SelectedIndicator else Color.Black
            )
        }
    }
}

@Composable
private fun MatchList(
    matches: List<MatchUi>,
    onClick: (Int) -> Unit
) {
    LazyColumn(
        modifier = Modifier
            .fillMaxSize()
            .padding(start = 20.dp, end = 20.dp, top = 30.dp, bottom = 15.dp),
        verticalArrangement = Arrangement.spacedBy(16.dp)
    ) {
        items(matches, key = { it.id }) { match ->
            MatchCard(match, onClick)
            Spacer(Modifier.height(20.dp))
        }
    }
}

@Composable
fun MatchCard(
    match: MatchUi,
    onClick: (Int) -> Unit,
    modifier: Modifier = Modifier,
) {
    Column(
        modifier = modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(16.dp))
            .clickable {onClick(match.id)}
            .background(CardColor)
            .padding(horizontal = 8.dp, vertical = 15.dp),
        verticalArrangement = Arrangement.SpaceBetween,
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Text(
            text = match.hall,
            color = CardMutedText,
            fontSize = 20.sp,
            lineHeight = 1.15.em,
            textAlign = TextAlign.Center
        )
        Spacer(Modifier.height(8.dp))

        Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically
        ) {
            TeamName(match.homeTeam, Modifier.weight(1f))
            Text(
                text = match.centerText,
                color = Color.White,
                fontSize = 30.sp,
                lineHeight = 1.15.em,
                softWrap = false,
                fontWeight = FontWeight.Bold,
                modifier = Modifier.padding(horizontal = 8.dp)
            )
            TeamName(match.awayTeam, Modifier.weight(1f))
        }

        Spacer(Modifier.height(8.dp))
        Text(text = match.date, color = CardMutedText, fontSize = 20.sp)
    }
}

@Composable
private fun TeamName(name: String, modifier: Modifier = Modifier) {
    FittingText(
        text = name,
        maxSize = 35.sp,
        color = Color.White,
        fontWeight = FontWeight.SemiBold,
        modifier = modifier
    )
}

@Composable
private fun FittingText(
    text: String,
    maxSize: TextUnit,
    color: Color,
    modifier: Modifier = Modifier,
    fontWeight: FontWeight = FontWeight.Normal
) {
    BasicText(
        text = text,
        modifier = modifier,
        style = TextStyle(
            color = color,
            fontWeight = fontWeight,
            textAlign = TextAlign.Center,
            lineHeight = 1.15.em
        ),
        maxLines = text.trim().split(" ").size,
        autoSize = TextAutoSize.StepBased(minFontSize = 10.sp, maxFontSize = maxSize)
    )
}

// ----------------------------- Preview -------------------------------------

private val previewUpcoming = listOf(
    MatchUi(1, "Premier League", "Arsenal", "Liverpool", "18:30", "20.12.2026."),
    MatchUi(2, "La Liga", "Real Madrid", "Barcelona", "21:00", "20.12.2026."),
    MatchUi(3, "Serie A", "Inter", "AC Milan", "19:30", "21.12.2026.")
)

private val previewPlayed = listOf(
    MatchUi(11, "Premier League", "Liverpool", "Man City", "2 - 1", "10.11.2026."),
    MatchUi(12, "La Liga", "Barcelona", "Real Madrid", "3 - 2", "09.11.2026."),
    MatchUi(13, "Serie A", "Inter", "Juventus", "1 - 1", "08.11.2026.")
)

@Preview(
    showBackground = true,
    device = "spec:width=1280dp,height=800dp,dpi=240"
)
@Composable
private fun MatchesContentPreview() {
    MatchesContent(
        state = MatchesUiState(
            upcoming = MatchesTabState(isLoading = false, matches = previewUpcoming),
            played = MatchesTabState(isLoading = false, matches = previewPlayed)
        ),
        onPlayedClick = {},
        onUpcomingClick = {},
        onRetryUpcoming = {},
        onRetryPlayed = {}
    )
}