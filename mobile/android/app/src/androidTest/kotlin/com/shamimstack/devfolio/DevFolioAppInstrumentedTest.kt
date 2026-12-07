package com.shamimstack.devfolio

import androidx.compose.ui.test.assertIsDisplayed
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.compose.ui.test.onNodeWithContentDescription
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.test.ext.junit.runners.AndroidJUnit4
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith

@RunWith(AndroidJUnit4::class)
class DevFolioAppInstrumentedTest {
    @get:Rule
    val composeRule = createAndroidComposeRule<MainActivity>()

    @Test
    fun allFiveNavigationTabsAndThemeToggleWorkWithoutCrash() {
        composeRule.onNodeWithText(">_ shamim").assertIsDisplayed()
        composeRule.onNodeWithText("Portfolio").assertIsDisplayed()
        composeRule.onNodeWithText("Store").assertIsDisplayed().performClick()
        composeRule.onNodeWithText("AI Brain").assertIsDisplayed().performClick()
        composeRule.onNodeWithText("Writing").assertIsDisplayed().performClick()
        composeRule.onNodeWithText("Account").assertIsDisplayed().performClick()
        composeRule.onNodeWithContentDescription("Toggle theme").assertIsDisplayed().performClick()
        composeRule.onNodeWithText("Portfolio").performClick()
    }
}
