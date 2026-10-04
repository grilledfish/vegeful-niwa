import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../l10n/app_strings.dart';

class HomeShell extends StatelessWidget {
  const HomeShell({required this.navigationShell, super.key});

  final StatefulNavigationShell navigationShell;

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text(AppStrings.appName)),
        body: navigationShell,
        bottomNavigationBar: NavigationBar(
          selectedIndex: navigationShell.currentIndex,
          onDestinationSelected: (index) => navigationShell.goBranch(
            index,
            initialLocation: index == navigationShell.currentIndex,
          ),
          destinations: const [
            NavigationDestination(
                icon: Icon(Icons.storefront_outlined),
                label: AppStrings.market),
            NavigationDestination(
                icon: Icon(Icons.book_outlined),
                label: AppStrings.acquisitions),
            NavigationDestination(
                icon: Icon(Icons.inventory_2_outlined),
                label: AppStrings.listings),
            NavigationDestination(
                icon: Icon(Icons.person_outline), label: AppStrings.myPage),
          ],
        ),
      );
}

class PlaceholderFeatureScreen extends StatelessWidget {
  const PlaceholderFeatureScreen({required this.title, super.key});

  final String title;

  @override
  Widget build(BuildContext context) => Center(child: Text('$titleを読み込みます'));
}
