allprojects {
    repositories {
        google()
        mavenCentral()
    }
}

val newBuildDir: Directory =
    rootProject.layout.buildDirectory
        .dir("../../build")
        .get()
rootProject.layout.buildDirectory.value(newBuildDir)

subprojects {
    val newSubprojectBuildDir: Directory = newBuildDir.dir(project.name)
    project.layout.buildDirectory.value(newSubprojectBuildDir)
}

subprojects {
    project.evaluationDependsOn(":app")
}

// Força compileSdk 36 em todos os plugins Android (ex.: file_picker ainda em 34).
gradle.projectsEvaluated {
    rootProject.subprojects.forEach { sub ->
        val android = sub.extensions.findByName("android") ?: return@forEach
        try {
            val setCompileSdk = android.javaClass.methods.firstOrNull { m ->
                m.name == "setCompileSdk" && m.parameterCount == 1
            }
            setCompileSdk?.invoke(android, 36)
        } catch (_: Exception) {
            // ignore
        }
        try {
            val setCompileSdkVersion = android.javaClass.methods.firstOrNull { m ->
                m.name == "setCompileSdkVersion" && m.parameterCount == 1
            }
            setCompileSdkVersion?.invoke(android, 36)
        } catch (_: Exception) {
            // ignore
        }
    }
}

tasks.register<Delete>("clean") {
    delete(rootProject.layout.buildDirectory)
}
