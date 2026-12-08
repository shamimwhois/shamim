package com.shamimstack.devfolio

import androidx.compose.ui.test.assertIsDisplayed
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.compose.ui.test.onNodeWithContentDescription
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.test.ext.junit.runners.AndroidJUnit4
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith

@RunWith(AndroidJUnit4::class)
class DevFolioAppInstrumentedTest {
    @get:Rule
    val composeRule = createAndroidComposeRule<MainActivity>()

    @Test
    fun allFiveNavigationTabsAccountSidebarDrawerAndThemeToggleWorkWithoutCrash() {
        composeRule.onNodeWithContentDescription("Open menu").assertIsDisplayed()
        composeRule.onNodeWithTag("nav_Portfolio").assertIsDisplayed()
        composeRule.onNodeWithTag("nav_Marketplace").assertIsDisplayed().performClick()
        composeRule.onNodeWithTag("nav_AiBrain").assertIsDisplayed().performClick()
        composeRule.onNodeWithTag("nav_Blog").assertIsDisplayed().performClick()

        // Tapping Account opens the clean Account Sidebar Drawer
        composeRule.onNodeWithTag("nav_Workspace").assertIsDisplayed().performClick()
        composeRule.waitForIdle()
        composeRule.onNodeWithContentDescription("Close sidebar").assertIsDisplayed()
        composeRule.onNodeWithText("APPEARANCE").performScrollTo().assertIsDisplayed()
        composeRule.onNodeWithText("QUICK ROLE LOGIN (LOCAL QA)").assertDoesNotExist()
        composeRule.onNodeWithText("API SERVER ENDPOINT").assertDoesNotExist()

        // Close drawer & toggle theme cleanly
        composeRule.onNodeWithContentDescription("Close sidebar").performClick()
        composeRule.waitForIdle()
        composeRule.onNodeWithContentDescription("Toggle theme").assertIsDisplayed().performClick()
        composeRule.onNodeWithTag("nav_Portfolio").performClick()
    }
}
