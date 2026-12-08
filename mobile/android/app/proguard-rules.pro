# ShamimStack Native Android R8 / ProGuard Rules
# Keep full dead-code & resource shrinking for minimal APK size, while disabling
# class/package obfuscation so Play Protect & mobile AV scanners inspect clean,
# transparent, auditable bytecode instead of obfuscated a.b.c classes.
-dontobfuscate

# Keep native JobService & Activity entrypoints
-keep class com.shamimstack.devfolio.core.notifications.NotificationSyncJobService { *; }

# Kotlinx Serialization
-keepattributes *Annotation*, InnerClasses
-dontnote kotlinx.serialization.AnnotationsKt

-keepclassmembers class kotlinx.serialization.json.** {
    *** Companion;
}
-keepclasseswithmembers class kotlinx.serialization.json.** {
    kotlinx.serialization.KSerializer serializer(...);
}

-keep,includedescriptorclasses class com.shamimstack.devfolio.core.model.**$$serializer { *; }
-keepclassmembers class com.shamimstack.devfolio.core.model.** {
    *** Companion;
}
-keepclasseswithmembers class com.shamimstack.devfolio.core.model.** {
    kotlinx.serialization.KSerializer serializer(...);
}

# OkHttp & Okio
-dontwarn okhttp3.**
-dontwarn okio.**
-dontwarn javax.annotation.**
-dontwarn org.conscrypt.**
-dontwarn org.bouncycastle.**
-dontwarn org.openjsse.**

# AndroidX Security Crypto / Tink
-dontwarn com.google.crypto.tink.**
-keepclassmembers class * extends com.google.crypto.tink.shaded.protobuf.GeneratedMessageLite {
    <fields>;
}
