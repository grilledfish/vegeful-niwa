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
    this.averageRating,
    this.ratingCount = 0,
    this.myRating,
    this.ratingDistribution = const {1: 0, 2: 0, 3: 0, 4: 0, 5: 0},
    this.consumptionRequired = true,
    this.isAcquired = false,
    this.apiStatus = 'PUBLIC',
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
  final String? averageRating;
  final int ratingCount;
  final int? myRating;
  final Map<int, int> ratingDistribution;
  final bool consumptionRequired;
  final bool isAcquired;
  final String apiStatus;

  RecipeListing copyWith({
    String? title,
    String? description,
    List<IngredientItem>? ingredients,
    bool? isAcquired,
    String? averageRating,
    int? ratingCount,
    int? myRating,
    bool clearMyRating = false,
    Map<int, int>? ratingDistribution,
    bool? consumptionRequired,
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
        averageRating: averageRating ?? this.averageRating,
        ratingCount: ratingCount ?? this.ratingCount,
        myRating: clearMyRating ? null : myRating ?? this.myRating,
        ratingDistribution: ratingDistribution ?? this.ratingDistribution,
        consumptionRequired: consumptionRequired ?? this.consumptionRequired,
        isAcquired: isAcquired ?? this.isAcquired,
        apiStatus: apiStatus,
      );
}

class RecipeRanking {
  const RecipeRanking({required this.rank, required this.listing});
  final int rank;
  final RecipeListing listing;
}

class RecipeRecommendation {
  const RecipeRecommendation({required this.listing, required this.reason});
  final RecipeListing listing;
  final String reason;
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
