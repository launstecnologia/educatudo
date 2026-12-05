import 'package:flutter/material.dart';

import 'school_switcher.dart';
import 'student_switcher.dart';

/// Bloco escola + aluno para o sheet de perfil da home (só App Educa).
class EducaContextSwitchers extends StatelessWidget {
  const EducaContextSwitchers({super.key});

  @override
  Widget build(BuildContext context) => const Column(
    mainAxisSize: MainAxisSize.min,
    children: [SchoolSwitcher(), SizedBox(height: 8), StudentSwitcher()],
  );
}
