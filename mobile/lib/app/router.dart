import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../features/acquisitions/presentation/acquisitions_screen.dart';
import '../features/acquisitions/presentation/forked_recipe_edit_screen.dart';
import '../features/auth/presentation/auth_controller.dart';
import '../features/auth/presentation/login_screen.dart';
import '../features/auth/presentation/splash_screen.dart';
import '../features/home/presentation/home_shell.dart';
import '../features/listings/presentation/listings_screen.dart';
import '../features/market/domain/market_models.dart';
import '../features/market/presentation/market_screen.dart';
import '../features/market/presentation/recipe_detail_screen.dart';
import '../features/market/presentation/report_screen.dart';
import '../features/points/presentation/points_screen.dart';
import '../features/profile/presentation/account_profile_screen.dart';
import '../features/profile/presentation/profile_screen.dart';
import '../features/settings/presentation/settings_screens.dart';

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
                builder: (context, state) => const AcquisitionsScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/listings',
                builder: (context, state) => const ListingsScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/my-page',
                builder: (context, state) => const ProfileScreen(),
              ),
            ],
          ),
        ],
      ),
      GoRoute(
        path: '/market/:id',
        builder: (context, state) =>
            RecipeDetailScreen(publicId: state.pathParameters['id']!),
      ),
      GoRoute(
        path: '/market/:id/report',
        builder: (context, state) =>
            ReportScreen(publicId: state.pathParameters['id']!),
      ),
      GoRoute(
        path: '/acquisitions/:id/edit',
        builder: (context, state) => ForkedRecipeEditScreen(
          publicId: state.pathParameters['id']!,
        ),
      ),
      GoRoute(
        path: '/listing/new',
        builder: (context, state) => const ListingFormScreen(),
      ),
      GoRoute(
        path: '/listing/edit',
        builder: (context, state) => const ListingFormScreen(),
      ),
      GoRoute(
        path: '/listing/:id',
        builder: (context, state) =>
            ListingDetailScreen(item: state.extra! as MyListing),
      ),
      GoRoute(
        path: '/account/edit',
        builder: (context, state) => const AccountProfileScreen(),
      ),
      GoRoute(
        path: '/profile/edit',
        builder: (context, state) => const ProfileEditScreen(),
      ),
      GoRoute(
        path: '/points',
        builder: (context, state) => const PointsScreen(),
      ),
      GoRoute(
        path: '/sessions',
        builder: (context, state) => const SessionsScreen(),
      ),
      GoRoute(
        path: '/settings',
        builder: (context, state) => const SettingsScreen(),
      ),
    ],
  );
});
