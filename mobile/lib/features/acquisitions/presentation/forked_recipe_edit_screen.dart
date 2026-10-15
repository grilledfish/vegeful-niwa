import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../../../core/widgets/async_value_view.dart';
import '../../market/domain/market_models.dart';

class ForkedRecipeEditScreen extends ConsumerStatefulWidget {
  const ForkedRecipeEditScreen({required this.publicId, super.key});

  final String publicId;

  @override
  ConsumerState<ForkedRecipeEditScreen> createState() =>
      _ForkedRecipeEditScreenState();
}

class _ForkedRecipeEditScreenState
    extends ConsumerState<ForkedRecipeEditScreen> {
  final _formKey = GlobalKey<FormState>();
  final _title = TextEditingController();
  final _description = TextEditingController();
  final List<_IngredientDraft> _ingredients = [];
  bool _initialized = false;
  bool _saving = false;

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    for (final ingredient in _ingredients) {
      ingredient.dispose();
    }
    super.dispose();
  }

  void _initialize(RecipeListing recipe) {
    if (_initialized) return;
    _initialized = true;
    _title.text = recipe.title;
    _description.text = recipe.description;
    _ingredients.addAll(recipe.ingredients.map(_IngredientDraft.fromItem));
  }

  void _addIngredient() => setState(() {
        _ingredients.add(_IngredientDraft.empty());
      });

  void _removeIngredient(int index) => setState(() {
        _ingredients.removeAt(index).dispose();
      });

  Future<void> _save() async {
    final form = _formKey.currentState;
    if (form == null || !form.validate()) return;
    if (_ingredients.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('材料を1件以上追加してください')),
      );
      return;
    }

    setState(() => _saving = true);
    try {
      await ref.read(marketRepositoryProvider).updateForkedRecipe(
            widget.publicId,
            title: _title.text,
            description: _description.text,
            ingredients: _ingredients.map((item) => item.toItem()).toList(),
          );
      ref.invalidate(forkedRecipeProvider(widget.publicId));
      ref.invalidate(acquisitionsProvider);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('forkしたレシピを保存しました')),
        );
        Navigator.pop(context);
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('保存できませんでした: $error')),
        );
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final recipe = ref.watch(forkedRecipeProvider(widget.publicId));
    return Scaffold(
      resizeToAvoidBottomInset: true,
      appBar: AppBar(title: const Text('forkレシピを編集')),
      body: AsyncValueView(
        value: recipe,
        onRetry: () => ref.invalidate(forkedRecipeProvider(widget.publicId)),
        data: (item) {
          _initialize(item);
          return Form(
            key: _formKey,
            child: ListView(
              keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 32),
              children: [
                const Text(
                  '元の公開レシピは変更されません。編集内容は自分のforkレシピだけに保存されます。',
                ),
                const SizedBox(height: 20),
                TextFormField(
                  key: const ValueKey('fork-title-field'),
                  controller: _title,
                  decoration: const InputDecoration(labelText: 'レシピ名'),
                  maxLength: 120,
                  scrollPadding: const EdgeInsets.only(bottom: 180),
                  textInputAction: TextInputAction.next,
                  validator: (value) => value == null || value.trim().isEmpty
                      ? 'レシピ名を入力してください'
                      : null,
                ),
                TextFormField(
                  key: const ValueKey('fork-description-field'),
                  controller: _description,
                  decoration: const InputDecoration(
                    labelText: '説明',
                    alignLabelWithHint: true,
                  ),
                  maxLines: 4,
                  maxLength: 2000,
                  scrollPadding: const EdgeInsets.only(bottom: 180),
                  textInputAction: TextInputAction.newline,
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Text('材料', style: Theme.of(context).textTheme.titleLarge),
                    const Spacer(),
                    TextButton.icon(
                      onPressed: _addIngredient,
                      icon: const Icon(Icons.add),
                      label: const Text('材料を追加'),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                ...List.generate(
                  _ingredients.length,
                  (index) => _IngredientEditor(
                    key: ValueKey(_ingredients[index]),
                    index: index,
                    draft: _ingredients[index],
                    onRemove: () => _removeIngredient(index),
                  ),
                ),
                const SizedBox(height: 12),
                FilledButton.icon(
                  key: const ValueKey('fork-save-button'),
                  onPressed: _saving ? null : _save,
                  icon: const Icon(Icons.save_outlined),
                  label: Text(_saving ? '保存しています…' : '変更を保存'),
                ),
                const SizedBox(height: 16),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _IngredientEditor extends StatelessWidget {
  const _IngredientEditor({
    required this.index,
    required this.draft,
    required this.onRemove,
    super.key,
  });

  final int index;
  final _IngredientDraft draft;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) => Card(
        margin: const EdgeInsets.only(bottom: 12),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
            children: [
              Row(
                children: [
                  Expanded(
                    child: TextFormField(
                      key: ValueKey('ingredient-name-$index'),
                      controller: draft.name,
                      decoration: const InputDecoration(labelText: '材料名'),
                      scrollPadding: const EdgeInsets.only(bottom: 180),
                      textInputAction: TextInputAction.next,
                      validator: (value) =>
                          value == null || value.trim().isEmpty
                              ? '材料名を入力してください'
                              : null,
                    ),
                  ),
                  IconButton(
                    onPressed: onRemove,
                    tooltip: '材料を削除',
                    icon: const Icon(Icons.delete_outline),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Row(
                children: [
                  Expanded(
                    flex: 2,
                    child: TextFormField(
                      key: ValueKey('ingredient-quantity-$index'),
                      controller: draft.quantity,
                      decoration: const InputDecoration(labelText: '分量'),
                      scrollPadding: const EdgeInsets.only(bottom: 180),
                      textInputAction: TextInputAction.next,
                      validator: (value) =>
                          value == null || value.trim().isEmpty
                              ? '分量を入力してください'
                              : null,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: TextFormField(
                      key: ValueKey('ingredient-unit-$index'),
                      controller: draft.unit,
                      decoration: const InputDecoration(labelText: '単位'),
                      scrollPadding: const EdgeInsets.only(bottom: 180),
                      textInputAction: TextInputAction.done,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      );
}

class _IngredientDraft {
  _IngredientDraft({
    required this.name,
    required this.quantity,
    required this.unit,
  });

  factory _IngredientDraft.fromItem(IngredientItem item) => _IngredientDraft(
        name: TextEditingController(text: item.name),
        quantity: TextEditingController(text: item.quantity),
        unit: TextEditingController(text: item.unit),
      );

  factory _IngredientDraft.empty() => _IngredientDraft(
        name: TextEditingController(),
        quantity: TextEditingController(),
        unit: TextEditingController(),
      );

  final TextEditingController name;
  final TextEditingController quantity;
  final TextEditingController unit;

  IngredientItem toItem() => IngredientItem(
        name: name.text.trim(),
        quantity: quantity.text.trim(),
        unit: unit.text.trim(),
      );

  void dispose() {
    name.dispose();
    quantity.dispose();
    unit.dispose();
  }
}
