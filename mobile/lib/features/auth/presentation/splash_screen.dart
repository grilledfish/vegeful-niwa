import 'package:flutter/material.dart';

import '../../../l10n/app_strings.dart';

class SplashScreen extends StatelessWidget {
  const SplashScreen({super.key});

  @override
  Widget build(BuildContext context) => Scaffold(
        body: Center(
          child: Semantics(
            label: AppStrings.loading,
            child: const CircularProgressIndicator(),
          ),
        ),
      );
}
