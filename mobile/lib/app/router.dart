import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../features/auth/presentation/auth_controller.dart';
import '../features/auth/presentation/login_screen.dart';
import '../features/auth/presentation/splash_screen.dart';
import '../features/home/presentation/home_shell.dart';
import '../features/market/presentation/market_screen.dart';
import '../l10n/app_strings.dart';

final routerProvider = Provider<GoRouter>((ref) {
  final auth = ref.watch(authControllerProvider);
  return GoRouter(
    initialLocation: '/splash',
    redirect: (context, state) {
      final path = state.matchedLocation;
      if (auth.status == AuthStatus.checking) {
        return path == '/splash' ? null : '/splash';
      }
      if (auth.status != AuthStatus.authenticated) {
        return path == '/login' ? null : '/login';
      }
      if (path == '/login' || path == '/splash') {
        return '/market';
      }
      return null;
    },
    routes: [
      GoRoute(
          path: '/splash', builder: (context, state) => const SplashScreen()),
      GoRoute(path: '/login', builder: (context, state) => const LoginScreen()),
      StatefulShellRoute.indexedStack(
        builder: (context, state, shell) => HomeShell(navigationShell: shell),
        branches: [
          StatefulShellBranch(
            routes: [
              GoRoute(
                  path: '/market',
                  builder: (context, state) => const MarketScreen())
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/acquisitions',
                builder: (context, state) => const PlaceholderFeatureScreen(
                    title: AppStrings.acquisitions),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/listings',
                builder: (context, state) =>
                    const PlaceholderFeatureScreen(title: AppStrings.listings),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/my-page',
                builder: (context, state) =>
                    const PlaceholderFeatureScreen(title: AppStrings.myPage),
              ),
            ],
          ),
        ],
      ),
    ],
  );
});
