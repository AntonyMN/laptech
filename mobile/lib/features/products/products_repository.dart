import 'dart:io';
import 'package:dio/dio.dart';
import '../../core/api/api_client.dart';
import '../../core/api/api_endpoints.dart';
import '../../core/database/app_database.dart';
import '../../core/models/category_model.dart';
import '../../core/models/product_model.dart';

class ProductsRepository {
  final ApiClient _api = ApiClient.instance;
  final AppDatabase _db = AppDatabase.instance;

  Future<List<ProductModel>> getProducts({
    String? search,
    int? categoryId,
    String? archiveFilter = 'active',
    bool? lowStock,
  }) async {
    try {
      final baseParams = <String, dynamic>{
        'per_page': 100,
      };
      if (search != null && search.trim().isNotEmpty) {
        baseParams['search'] = search.trim();
      }
      if (categoryId != null && categoryId > 0) {
        baseParams['category_id'] = categoryId;
      }
      if (archiveFilter != null && archiveFilter.isNotEmpty) {
        baseParams['archive_filter'] = archiveFilter;
      }
      if (lowStock == true) {
        baseParams['low_stock'] = 1;
      }

      final allProducts = <ProductModel>[];
      int page = 1;
      int lastPage = 1;

      do {
        final response = await _api.get(
          ApiEndpoints.products,
          queryParameters: {...baseParams, 'page': page},
        );

        final payload = response.data;
        final listData = payload is Map ? (payload['data'] as List? ?? []) : (payload is List ? payload : <dynamic>[]);
        for (final item in listData) {
          if (item is Map<String, dynamic>) {
            allProducts.add(ProductModel.fromJson(item));
          } else if (item is Map) {
            allProducts.add(ProductModel.fromJson(Map<String, dynamic>.from(item)));
          }
        }

        lastPage = payload is Map && payload['last_page'] != null
            ? int.tryParse(payload['last_page'].toString()) ?? 1
            : 1;
        page++;
      } while (page <= lastPage && page <= 10);

      // Isolate SQLite caching so any local DB edge case never drops live API results
      try {
        await _db.cacheProducts(allProducts);
      } catch (_) {}

      return allProducts;
    } catch (e) {
      // Offline fallback from SQLite when available
      try {
        final cached = await _db.getCachedProducts(
          search: search,
          categoryId: categoryId,
          archiveFilter: archiveFilter,
        );
        if (cached.isNotEmpty) {
          return cached;
        }
      } catch (_) {}
      rethrow;
    }
  }

  Future<ProductModel> createProduct({
    required String name,
    String? slug,
    required int categoryId,
    required String description,
    required double price,
    int? stock,
    required String status,
    bool isFeatured = false,
    bool isOutOfMarket = false,
    String? image,
    File? imageFile,
    Map<String, dynamic>? specifications,
  }) async {
    dynamic data;
    if (imageFile != null) {
      final formData = FormData.fromMap({
        'name': name,
        'category_id': categoryId,
        'description': description,
        'price': price,
        'status': status,
        'is_featured': isFeatured ? 1 : 0,
        'is_out_of_market': isOutOfMarket ? 1 : 0,
        'image_file': await MultipartFile.fromFile(imageFile.path, filename: imageFile.path.split('/').last),
      });
      if (stock != null) formData.fields.add(MapEntry('stock', stock.toString()));
      if (slug != null && slug.isNotEmpty) formData.fields.add(MapEntry('slug', slug));
      if (image != null && image.isNotEmpty) formData.fields.add(MapEntry('image', image));
      if (specifications != null) formData.fields.add(MapEntry('specifications', specifications.toString()));
      data = formData;
    } else {
      data = {
        'name': name,
        'slug': slug,
        'category_id': categoryId,
        'description': description,
        'price': price,
        'stock': stock,
        'status': status,
        'is_featured': isFeatured,
        'is_out_of_market': isOutOfMarket,
        'image': image,
        'specifications': specifications,
      };
    }

    final response = await _api.post(ApiEndpoints.products, data: data);
    return ProductModel.fromJson(response.data['product']);
  }

  Future<ProductModel> updateProduct({
    required int id,
    String? name,
    String? slug,
    int? categoryId,
    String? description,
    double? price,
    int? stock,
    String? status,
    bool? isFeatured,
    bool? isOutOfMarket,
    String? image,
    File? imageFile,
    Map<String, dynamic>? specifications,
  }) async {
    dynamic data;
    if (imageFile != null) {
      final formData = FormData.fromMap({
        'image_file': await MultipartFile.fromFile(imageFile.path, filename: imageFile.path.split('/').last),
      });
      if (name != null) formData.fields.add(MapEntry('name', name));
      if (slug != null) formData.fields.add(MapEntry('slug', slug));
      if (categoryId != null) formData.fields.add(MapEntry('category_id', categoryId.toString()));
      if (description != null) formData.fields.add(MapEntry('description', description));
      if (price != null) formData.fields.add(MapEntry('price', price.toString()));
      if (stock != null) formData.fields.add(MapEntry('stock', stock.toString()));
      if (status != null) formData.fields.add(MapEntry('status', status));
      if (isFeatured != null) formData.fields.add(MapEntry('is_featured', isFeatured ? '1' : '0'));
      if (isOutOfMarket != null) formData.fields.add(MapEntry('is_out_of_market', isOutOfMarket ? '1' : '0'));
      if (specifications != null) formData.fields.add(MapEntry('specifications', specifications.toString()));
      data = formData;
    } else {
      data = <String, dynamic>{};
      if (name != null) data['name'] = name;
      if (slug != null) data['slug'] = slug;
      if (categoryId != null) data['category_id'] = categoryId;
      if (description != null) data['description'] = description;
      if (price != null) data['price'] = price;
      if (stock != null) data['stock'] = stock;
      if (status != null) data['status'] = status;
      if (isFeatured != null) data['is_featured'] = isFeatured;
      if (isOutOfMarket != null) data['is_out_of_market'] = isOutOfMarket;
      if (image != null) data['image'] = image;
      if (specifications != null) data['specifications'] = specifications;
    }

    // POST /api/v1/products/{id} supports multipart updates cleanly in Laravel
    final response = await _api.post('${ApiEndpoints.products}/$id', data: data);
    return ProductModel.fromJson(response.data['product']);
  }

  Future<void> deleteProduct(int id) async {
    await _api.delete('${ApiEndpoints.products}/$id');
  }

  Future<void> archiveProduct(int id) async {
    await _api.post('${ApiEndpoints.products}/$id/archive');
  }

  Future<void> restoreProduct(int id) async {
    await _api.post('${ApiEndpoints.products}/$id/restore');
  }

  Future<void> toggleMarketStatus(int id) async {
    await _api.post('/v1/products/$id/toggle-market');
  }

  // --- AI Product Automation Methods ---

  Future<String> generateAiBatch({
    required String prompt,
    required List<File> imageFiles,
    required List<bool> modifyFlags,
    int? fallbackCategoryId,
  }) async {
    final formData = FormData();
    formData.fields.add(MapEntry('prompt', prompt));
    if (fallbackCategoryId != null) {
      formData.fields.add(MapEntry('fallback_category_id', fallbackCategoryId.toString()));
    }

    for (int i = 0; i < imageFiles.length; i++) {
      final file = imageFiles[i];
      final modify = i < modifyFlags.length ? modifyFlags[i] : false;
      formData.files.add(MapEntry(
        'images[$i]',
        await MultipartFile.fromFile(file.path, filename: file.path.split('/').last),
      ));
      formData.fields.add(MapEntry('modify_flags[$i]', modify ? '1' : '0'));
    }

    final response = await _api.post(ApiEndpoints.aiGenerateBatch, data: formData);
    return response.data['task_id'].toString();
  }

  Future<Map<String, dynamic>> commitAiBatch(List<Map<String, dynamic>> products) async {
    final response = await _api.post(ApiEndpoints.aiCommitBatch, data: {
      'products': products,
    });
    return Map<String, dynamic>.from(response.data);
  }

  Future<String> startAiBulkEdit({
    required List<int> productIds,
    required String instructions,
  }) async {
    final response = await _api.post(ApiEndpoints.aiBulkEdit, data: {
      'product_ids': productIds,
      'instructions': instructions,
    });
    return response.data['task_id'].toString();
  }

  Future<Map<String, dynamic>> commitAiBulkEdit(List<Map<String, dynamic>> items) async {
    final response = await _api.post(ApiEndpoints.aiCommitBulkEdit, data: {
      'items': items,
    });
    return Map<String, dynamic>.from(response.data);
  }

  Future<String> regenerateAiImage({
    int? productId,
    String? productName,
    String? prompt,
  }) async {
    final response = await _api.post(ApiEndpoints.aiRegenerateImage, data: {
      'product_id': productId,
      'product_name': productName,
      'prompt': prompt,
    });
    return response.data['task_id'].toString();
  }

  Future<String> regenerateAiContent({
    int? productId,
    String? productName,
    String? status,
    String? description,
    Map<String, dynamic>? specifications,
    String? guidance,
  }) async {
    final response = await _api.post(ApiEndpoints.aiRegenerateContent, data: {
      'product_id': productId,
      'product_name': productName,
      'status': status,
      'description': description,
      'specifications': specifications,
      'guidance': guidance,
    });
    return response.data['task_id'].toString();
  }

  Future<List<CategoryModel>> getCategories() async {
    try {
      final response = await _api.get(ApiEndpoints.categories);
      final listData = response.data['categories'] as List? ?? [];
      return listData.map((json) => CategoryModel.fromJson(json)).toList();
    } catch (_) {
      return [];
    }
  }
}
