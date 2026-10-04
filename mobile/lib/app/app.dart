import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/api/api_config.dart';
import '../l10n/app_strings.dart';
import 'router.dart';
import 'theme/app_theme.dart';

class RecipeMarketApp extends ConsumerWidget {
  const RecipeMarketApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    ApiConfig.validate();
    final router = ref.watch(routerProvider);
    return MaterialApp.router(
      title: AppStrings.appName,
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light,
      locale: const Locale('ja'),
      supportedLocales: const [Locale('ja')],
      localizationsDelegates: const [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      routerConfig: router,
    );
  }
}

