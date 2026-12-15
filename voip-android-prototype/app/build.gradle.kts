plugins { id("com.android.application"); id("org.jetbrains.kotlin.android") }
android {
    namespace = "ir.enshaa.voip"
    compileSdk = 35
    defaultConfig {
        applicationId = "ir.enshaa.voip"
        minSdk = 26
        targetSdk = 35
        versionCode = 2
        versionName = "0.2-voip-shift-preview"
    }
    compileOptions { sourceCompatibility = JavaVersion.VERSION_17; targetCompatibility = JavaVersion.VERSION_17 }
    kotlinOptions { jvmTarget = "17" }
}
dependencies {
    implementation("org.linphone:linphone-sdk-android:5.5.28") // LGPL/GPL licensing review required; published artifact GPLv3
    implementation("androidx.core:core-ktx:1.15.0")
    implementation("androidx.activity:activity-ktx:1.9.3")
    implementation("androidx.lifecycle:lifecycle-runtime-ktx:2.8.7")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.9.0")
}
