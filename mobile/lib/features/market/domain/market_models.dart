class IngredientItem {
  const IngredientItem(
      {required this.name, required this.quantity, required this.unit});
  final String name;
  final String quantity;
  final String unit;
}

class RecipeListing {
  const RecipeListing({
    required this.publicId,
    required this.title,
    required this.description,
    required this.ownerName,
    required this.ownerBio,
    required this.imageUrl,
    required this.ingredients,
    required this.publishedAt,
    this.forkCost = 5,
    this.authorIncentive = 5,
    this.voteCount = 0,
    this.hasManualVoted = false,
    this.isAcquired = false,
  });

  final String publicId;
  final String title;
  final String description;
  final String ownerName;
  final String ownerBio;
  final String imageUrl;
  final List<IngredientItem> ingredients;
  final DateTime publishedAt;
  final int forkCost;
  final int authorIncentive;
  final int voteCount;
  final bool hasManualVoted;
  final bool isAcquired;

  RecipeListing copyWith({
    String? title,
    String? description,
    List<IngredientItem>? ingredients,
    bool? isAcquired,
    int? voteCount,
    bool? hasManualVoted,
  }) =>
      RecipeListing(
        publicId: publicId,
        title: title ?? this.title,
        description: description ?? this.description,
        ownerName: ownerName,
        ownerBio: ownerBio,
        imageUrl: imageUrl,
        ingredients: ingredients ?? this.ingredients,
        publishedAt: publishedAt,
        forkCost: forkCost,
        authorIncentive: authorIncentive,
        voteCount: voteCount ?? this.voteCount,
        hasManualVoted: hasManualVoted ?? this.hasManualVoted,
        isAcquired: isAcquired ?? this.isAcquired,
      );
}

enum ListingStatus {
  draft,
  reviewing,
  changesRequested,
  approved,
  published,
  hidden,
  suspended,
  archived
}

extension ListingStatusLabel on ListingStatus {
  String get label => switch (this) {
        ListingStatus.draft => '下書き',
        ListingStatus.reviewing => '審査中',
        ListingStatus.changesRequested => '修正が必要',
        ListingStatus.approved => '公開できます',
        ListingStatus.published => '公開中',
        ListingStatus.hidden => '非公開',
        ListingStatus.suspended => '公開停止',
        ListingStatus.archived => '終了',
      };
}

class MyListing {
  const MyListing({
    required this.publicId,
    required this.title,
    required this.status,
    required this.updatedAt,
    this.reviewMessage,
  });
  final String publicId;
  final String title;
  final ListingStatus status;
  final DateTime updatedAt;
  final String? reviewMessage;
}

class PointEntry {
  const PointEntry(
      {required this.label, required this.amount, required this.occurredAt});
  final String label;
  final int amount;
  final DateTime occurredAt;
}
