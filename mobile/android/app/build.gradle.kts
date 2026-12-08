import java.io.File
import java.io.FileInputStream
import java.net.Inet4Address
import java.net.NetworkInterface
import java.util.Properties

fun detectHostLanBaseUrl(): String {
  return try {
    val interfaces = NetworkInterface.getNetworkInterfaces()?.toList().orEmpty()
    val candidate = interfaces
      .asSequence()
      .filter { it.isUp && !it.isLoopback && !it.isVirtual }
      .filter {
        val name = it.displayName.lowercase()
        !name.contains("vmware") && !name.contains("virtual") && !name.contains("radmin") && !name.contains("hyper-v") && !name.contains("vethernet")
      }
      .flatMap { it.inetAddresses.toList().asSequence() }
      .filterIsInstance<Inet4Address>()
      .map { it.hostAddress }
      .firstOrNull { ip -> ip.startsWith("192.168.") || ip.startsWith("10.") || ip.startsWith("172.") }
    if (!candidate.isNullOrBlank()) "http://$candidate:8000/api/v1" else ""
  } catch (_: Throwable) {
    ""
  }
}

plugins {
  alias(libs.plugins.android.application)
  alias(libs.plugins.compose.compiler)
  alias(libs.plugins.kotlin.serialization)
}

android {
  namespace = "com.shamimstack.devfolio"
  compileSdk = 36

  val releaseVersionName = (project.findProperty("appVersionName") as String?)?.takeIf { it.isNotBlank() } ?: "4.3.0"
  val releaseVersionCode = (project.findProperty("appVersionCode") as String?)?.toIntOrNull() ?: 3

  val keystorePropsFile = rootProject.file("keystore.properties")
  val keystoreProps = Properties().apply {
    if (keystorePropsFile.exists()) {
      FileInputStream(keystorePropsFile).use { load(it) }
    }
  }
  val ksPath = System.getenv("ANDROID_KEYSTORE_PATH")?.takeIf { it.isNotBlank() }
    ?: keystoreProps.getProperty("storeFile")
  val ksPassword = System.getenv("ANDROID_KEYSTORE_PASSWORD")?.takeIf { it.isNotBlank() }
    ?: keystoreProps.getProperty("storePassword")
  val ksKeyAlias = System.getenv("ANDROID_KEY_ALIAS")?.takeIf { it.isNotBlank() }
    ?: keystoreProps.getProperty("keyAlias")
  val ksKeyPassword = System.getenv("ANDROID_KEY_PASSWORD")?.takeIf { it.isNotBlank() }
    ?: keystoreProps.getProperty("keyPassword")
  val resolvedKsFile = ksPath?.let { path ->
    val direct = File(path)
    if (direct.isAbsolute) direct else rootProject.file(path)
  }
  val hasReleaseSigning = resolvedKsFile != null && resolvedKsFile.exists() &&
    !ksPassword.isNullOrBlank() && !ksKeyAlias.isNullOrBlank() && !ksKeyPassword.isNullOrBlank()

  signingConfigs {
    if (hasReleaseSigning) {
      create("release") {
        storeFile = resolvedKsFile
        storePassword = ksPassword
        keyAlias = ksKeyAlias
        keyPassword = ksKeyPassword
        enableV1Signing = false
        enableV2Signing = true
        enableV3Signing = true
      }
    }
  }

  defaultConfig {
    applicationId = "com.shamimstack.devfolio"
    minSdk = 26
    targetSdk = 36
    versionCode = releaseVersionCode
    versionName = releaseVersionName

    testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    buildConfigField("String", "API_BASE_URL", "\"http://127.0.0.1:8000/api/v1\"")
    buildConfigField("String", "LAN_API_BASE_URL", "\"${detectHostLanBaseUrl()}\"")
  }

  buildTypes {
    debug {
      buildConfigField("String", "API_BASE_URL", "\"http://127.0.0.1:8000/api/v1\"")
      buildConfigField("String", "LAN_API_BASE_URL", "\"${detectHostLanBaseUrl()}\"")
    }
    release {
      isMinifyEnabled = true
      isShrinkResources = true
      if (hasReleaseSigning) {
        signingConfig = signingConfigs.getByName("release")
      }
      buildConfigField("String", "API_BASE_URL", "\"https://www.shamimstack.com/api/v1\"")
      buildConfigField("String", "LAN_API_BASE_URL", "\"\"")
      proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
    }
  }

  compileOptions {
    sourceCompatibility = JavaVersion.VERSION_17
    targetCompatibility = JavaVersion.VERSION_17
  }

  buildFeatures {
    compose = true
    aidl = false
    buildConfig = true
    shaders = false
  }

  packaging {
    resources {
      excludes += "/META-INF/{AL2.0,LGPL2.1}"
    }
  }
}

kotlin {
  jvmToolchain(17)
}

dependencies {
  val composeBom = platform(libs.androidx.compose.bom)
  implementation(composeBom)
  androidTestImplementation(composeBom)

  implementation(libs.androidx.core.ktx)
  implementation(libs.androidx.lifecycle.runtime.ktx)
  implementation(libs.androidx.activity.compose)
  implementation(libs.androidx.lifecycle.runtime.compose)
  implementation(libs.androidx.lifecycle.viewmodel.compose)
  implementation(libs.androidx.browser)
  implementation(libs.androidx.security.crypto)

  implementation(libs.androidx.compose.ui)
  implementation(libs.androidx.compose.ui.tooling.preview)
  implementation(libs.androidx.compose.material3)
  implementation(libs.androidx.compose.material.icons)

  implementation(libs.okhttp)
  implementation(libs.kotlinx.serialization.json)

  debugImplementation(libs.androidx.compose.ui.tooling)
  debugImplementation(libs.androidx.compose.ui.test.manifest)

  testImplementation(libs.junit)
  testImplementation(libs.kotlinx.coroutines.test)
  testImplementation(libs.okhttp.mockwebserver)

  androidTestImplementation(libs.androidx.compose.ui.test.junit4)
  androidTestImplementation(libs.androidx.test.core)
  androidTestImplementation(libs.androidx.test.ext.junit)
  androidTestImplementation(libs.androidx.test.runner)
  androidTestImplementation(libs.androidx.test.espresso.core)
}
