from __future__ import annotations

import csv
import json
import math
import random
from collections import defaultdict
from datetime import datetime
from pathlib import Path


PROJECT_ROOT = Path(__file__).resolve().parents[1]
DATASET_PATH = PROJECT_ROOT / "data" / "raw" / "ml-latest-small"
PROCESSED_PATH = PROJECT_ROOT / "data" / "processed"
RESULTS_PATH = PROJECT_ROOT / "results"

MIN_USER_RATINGS = 20
MIN_MOVIE_RATINGS = 20
TEST_RATIO = 0.2
TOP_N = 10
RANDOM_SEED = 42
CONTENT_WEIGHT = 0.7
CLUSTER_WEIGHT = 0.3


def read_movies() -> tuple[dict[int, dict[str, object]], list[str]]:
    movies: dict[int, dict[str, object]] = {}
    genre_set: set[str] = set()

    with (DATASET_PATH / "movies.csv").open("r", encoding="utf-8", newline="") as handle:
        reader = csv.DictReader(handle)
        for row in reader:
            movie_id = int(row["movieId"])
            genres = parse_genres(row["genres"])
            year = extract_year(row["title"])

            for genre in genres:
                genre_set.add(genre)

            movies[movie_id] = {
                "movie_id": movie_id,
                "title": row["title"],
                "year": year,
                "genres": genres,
            }

    all_genres = sorted(genre_set)
    for movie in movies.values():
        genre_vector = {genre: 0.0 for genre in all_genres}
        for genre in movie["genres"]:
            genre_vector[genre] = 1.0
        movie["genre_vector"] = genre_vector

    return movies, all_genres


def read_ratings() -> list[dict[str, object]]:
    ratings: list[dict[str, object]] = []
    with (DATASET_PATH / "ratings.csv").open("r", encoding="utf-8", newline="") as handle:
        reader = csv.DictReader(handle)
        for row in reader:
            ratings.append(
                {
                    "user_id": int(row["userId"]),
                    "movie_id": int(row["movieId"]),
                    "rating": float(row["rating"]),
                    "timestamp": int(row["timestamp"]),
                }
            )

    ratings.sort(key=lambda item: (item["user_id"], item["movie_id"]))
    return ratings


def parse_genres(raw_genres: str) -> list[str]:
    if raw_genres == "(no genres listed)":
        return []
    return [genre.strip() for genre in raw_genres.split("|") if genre.strip()]


def extract_year(title: str) -> int | None:
    if len(title) >= 6 and title[-1] == ")" and title[-6] == "(":
        candidate = title[-5:-1]
        if candidate.isdigit():
            return int(candidate)
    return None


def filter_ratings(ratings: list[dict[str, object]]) -> tuple[list[dict[str, object]], list[int]]:
    user_counts: dict[int, int] = defaultdict(int)
    movie_counts: dict[int, int] = defaultdict(int)

    for rating in ratings:
        user_counts[int(rating["user_id"])] += 1
        movie_counts[int(rating["movie_id"])] += 1

    allowed_users = {user_id for user_id, count in user_counts.items() if count >= MIN_USER_RATINGS}
    allowed_movies = {movie_id for movie_id, count in movie_counts.items() if count >= MIN_MOVIE_RATINGS}

    filtered = [
        rating
        for rating in ratings
        if int(rating["user_id"]) in allowed_users and int(rating["movie_id"]) in allowed_movies
    ]

    return filtered, sorted(allowed_movies)


def split_train_test(ratings: list[dict[str, object]]) -> tuple[list[dict[str, object]], list[dict[str, object]]]:
    by_user: dict[int, list[dict[str, object]]] = defaultdict(list)
    for rating in ratings:
        by_user[int(rating["user_id"])].append(rating)

    train: list[dict[str, object]] = []
    test: list[dict[str, object]] = []

    for user_id, user_ratings in sorted(by_user.items()):
        ordered = sorted(user_ratings, key=lambda item: int(item["movie_id"]))
        rng = random.Random(RANDOM_SEED + user_id)
        rng.shuffle(ordered)

        test_count = int(math.floor(len(ordered) * TEST_RATIO))
        test_count = max(1, min(test_count, len(ordered) - 1))

        test.extend(ordered[:test_count])
        train.extend(ordered[test_count:])

    return train, test


def build_user_profiles(
    train_ratings: list[dict[str, object]],
    movies: dict[int, dict[str, object]],
    genres: list[str],
) -> dict[int, dict[str, float]]:
    genre_totals: dict[int, dict[str, float]] = defaultdict(lambda: defaultdict(float))
    genre_counts: dict[int, dict[str, int]] = defaultdict(lambda: defaultdict(int))

    for rating in train_ratings:
        user_id = int(rating["user_id"])
        movie = movies.get(int(rating["movie_id"]))
        if movie is None:
            continue

        for genre in movie["genres"]:
            genre_totals[user_id][genre] += float(rating["rating"])
            genre_counts[user_id][genre] += 1

    profiles: dict[int, dict[str, float]] = {}
    for user_id in sorted(genre_totals):
        profile = {}
        for genre in genres:
            count = genre_counts[user_id].get(genre, 0)
            total = genre_totals[user_id].get(genre, 0.0)
            profile[genre] = round(total / count, 4) if count > 0 else 0.0
        profiles[user_id] = profile

    return profiles


def standardize_profiles(
    profiles: dict[int, dict[str, float]],
    genres: list[str],
) -> tuple[list[list[float]], dict[str, float], dict[str, float]]:
    count = len(profiles)
    means: dict[str, float] = {}
    stds: dict[str, float] = {}

    for genre in genres:
        means[genre] = sum(profile[genre] for profile in profiles.values()) / count if count else 0.0

    for genre in genres:
        variance = (
            sum((profile[genre] - means[genre]) ** 2 for profile in profiles.values()) / count if count else 0.0
        )
        std = math.sqrt(variance)
        stds[genre] = std if std > 0.0 else 1.0

    standardized = []
    for user_id in sorted(profiles):
        profile = profiles[user_id]
        standardized.append([(profile[genre] - means[genre]) / stds[genre] for genre in genres])

    return standardized, means, stds


class KMeans:
    def __init__(self, clusters: int, max_iterations: int = 100, seed: int = RANDOM_SEED) -> None:
        self.clusters = clusters
        self.max_iterations = max_iterations
        self.seed = seed
        self.centroids: list[list[float]] = []
        self.labels: list[int] = []

    def fit(self, samples: list[list[float]]) -> None:
        if not samples:
            raise ValueError("Nao ha amostras para clusterizar.")
        if self.clusters < 2 or self.clusters > len(samples):
            raise ValueError("Numero de clusters invalido.")

        rng = random.Random(self.seed)
        indices = list(range(len(samples)))
        rng.shuffle(indices)
        self.centroids = [samples[index][:] for index in indices[: self.clusters]]
        labels = [0] * len(samples)

        for _ in range(self.max_iterations):
            changed = False
            for index, point in enumerate(samples):
                best_cluster = 0
                best_distance = math.inf

                for cluster_index, centroid in enumerate(self.centroids):
                    distance = euclidean_distance(point, centroid)
                    if distance < best_distance:
                        best_distance = distance
                        best_cluster = cluster_index

                if labels[index] != best_cluster:
                    labels[index] = best_cluster
                    changed = True

            updated_centroids = self.recalculate_centroids(samples, labels)
            if updated_centroids == self.centroids and not changed:
                break
            self.centroids = updated_centroids

        self.labels = labels

    def recalculate_centroids(self, samples: list[list[float]], labels: list[int]) -> list[list[float]]:
        dimensions = len(samples[0])
        sums = [[0.0] * dimensions for _ in range(self.clusters)]
        counts = [0] * self.clusters

        for point, label in zip(samples, labels):
            counts[label] += 1
            for dimension, value in enumerate(point):
                sums[label][dimension] += value

        centroids = []
        for cluster_index, sum_vector in enumerate(sums):
            if counts[cluster_index] == 0:
                centroids.append(self.centroids[cluster_index][:])
                continue
            centroids.append([value / counts[cluster_index] for value in sum_vector])

        return centroids

    @staticmethod
    def silhouette_score(samples: list[list[float]], labels: list[int]) -> float:
        if len(samples) < 3:
            return 0.0

        clusters: dict[int, list[int]] = defaultdict(list)
        for index, label in enumerate(labels):
            clusters[label].append(index)

        scores = []
        for index, point in enumerate(samples):
            label = labels[index]
            in_cluster = clusters.get(label, [])
            if len(in_cluster) <= 1:
                scores.append(0.0)
                continue

            a = average_distance_to_cluster(index, samples, in_cluster)
            b = math.inf

            for other_label, members in clusters.items():
                if other_label == label or not members:
                    continue
                distance = average_distance_to_cluster(index, samples, members)
                if distance < b:
                    b = distance

            if not math.isfinite(b) or max(a, b) == 0.0:
                scores.append(0.0)
                continue

            scores.append((b - a) / max(a, b))

        return sum(scores) / len(scores)


def euclidean_distance(left: list[float], right: list[float]) -> float:
    return math.sqrt(sum((left_value - right_value) ** 2 for left_value, right_value in zip(left, right)))


def average_distance_to_cluster(source_index: int, samples: list[list[float]], cluster_member_indices: list[int]) -> float:
    distances = []
    for member_index in cluster_member_indices:
        if member_index == source_index:
            continue
        distances.append(euclidean_distance(samples[source_index], samples[member_index]))
    return sum(distances) / len(distances) if distances else 0.0


def select_best_cluster_count(samples: list[list[float]]) -> tuple[int, float, dict[int, float]]:
    best_k = 3
    best_score = -math.inf
    scores: dict[int, float] = {}

    for k in range(3, 7):
        kmeans = KMeans(k)
        kmeans.fit(samples)
        score = KMeans.silhouette_score(samples, kmeans.labels)
        scores[k] = round(score, 4)
        if score > best_score:
            best_score = score
            best_k = k

    return best_k, best_score, scores


def build_cluster_movie_stats(train_with_cluster: list[dict[str, object]]) -> dict[int, dict[int, dict[str, float | int]]]:
    stats: dict[int, dict[int, dict[str, float | int]]] = defaultdict(lambda: defaultdict(dict))

    for rating in train_with_cluster:
        cluster = int(rating["cluster"])
        movie_id = int(rating["movie_id"])
        current = stats[cluster][movie_id]
        current["sum"] = float(current.get("sum", 0.0)) + float(rating["rating"])
        current["count"] = int(current.get("count", 0)) + 1

    cluster_movie_stats: dict[int, dict[int, dict[str, float | int]]] = {}
    for cluster, movies in stats.items():
        max_count = max(int(item["count"]) for item in movies.values())
        cluster_movie_stats[cluster] = {}
        for movie_id, movie_stats in movies.items():
            mean = float(movie_stats["sum"]) / int(movie_stats["count"])
            popularity = int(movie_stats["count"]) / max_count if max_count else 0.0
            score = round(((mean / 5.0) * 0.8) + (popularity * 0.2), 6)
            cluster_movie_stats[cluster][movie_id] = {
                "score": score,
                "mean": round(mean, 4),
                "count": int(movie_stats["count"]),
            }

    return cluster_movie_stats


def build_seen_movies(train_ratings: list[dict[str, object]]) -> dict[int, set[int]]:
    seen: dict[int, set[int]] = defaultdict(set)
    for rating in train_ratings:
        seen[int(rating["user_id"])].add(int(rating["movie_id"]))
    return seen


def build_relevant_movies(test_ratings: list[dict[str, object]]) -> dict[int, set[int]]:
    relevant: dict[int, set[int]] = defaultdict(set)
    for rating in test_ratings:
        if float(rating["rating"]) >= 4.0:
            relevant[int(rating["user_id"])].add(int(rating["movie_id"]))
    return relevant


def build_user_rating_stats(
    train_ratings: list[dict[str, object]],
    test_ratings: list[dict[str, object]],
    relevant_by_user: dict[int, set[int]],
) -> dict[int, dict[str, float | int]]:
    stats: dict[int, dict[str, float | int]] = defaultdict(dict)

    for rating in train_ratings:
        user_id = int(rating["user_id"])
        stats[user_id]["train_count"] = int(stats[user_id].get("train_count", 0)) + 1
        stats[user_id]["train_sum"] = float(stats[user_id].get("train_sum", 0.0)) + float(rating["rating"])

    for rating in test_ratings:
        user_id = int(rating["user_id"])
        stats[user_id]["test_count"] = int(stats[user_id].get("test_count", 0)) + 1

    final_stats: dict[int, dict[str, float | int]] = {}
    for user_id, user_stats in stats.items():
        train_count = int(user_stats.get("train_count", 0))
        test_count = int(user_stats.get("test_count", 0))
        train_sum = float(user_stats.get("train_sum", 0.0))
        final_stats[user_id] = {
            "train_count": train_count,
            "test_count": test_count,
            "train_average": round(train_sum / train_count, 4) if train_count else 0.0,
            "relevant_test_count": len(relevant_by_user.get(user_id, set())),
        }

    return final_stats


def normalize_vector(vector: dict[str, float], genres: list[str]) -> dict[str, float]:
    max_value = max((vector[genre] for genre in genres), default=0.0)
    divider = max_value if max_value > 0.0 else 1.0
    return {genre: vector[genre] / divider for genre in genres}


def cosine_similarity(left: dict[str, float], right: dict[str, float], genres: list[str]) -> float:
    dot = sum(left.get(genre, 0.0) * right.get(genre, 0.0) for genre in genres)
    norm_left = math.sqrt(sum(left.get(genre, 0.0) ** 2 for genre in genres))
    norm_right = math.sqrt(sum(right.get(genre, 0.0) ** 2 for genre in genres))
    if norm_left == 0.0 or norm_right == 0.0:
        return 0.0
    return dot / (norm_left * norm_right)


def rank_genres_with_scores(profile: dict[str, float], limit: int) -> list[dict[str, float | str]]:
    ranked = sorted(profile.items(), key=lambda item: (-item[1], item[0]))
    return [{"genre": genre, "score": round(score, 4)} for genre, score in ranked[:limit]]


def find_matched_genres(top_genres: list[dict[str, float | str]], movie_genres: list[str]) -> list[str]:
    top_genre_names = [str(item["genre"]) for item in top_genres]
    matches = [genre for genre in top_genre_names if genre in movie_genres]
    return matches[:3]


def build_recommendation_reason(matched_genres: list[str], cluster: int, content_score: float, cluster_score: float) -> str:
    if matched_genres:
        genre_part = "combina com " + ", ".join(matched_genres)
    else:
        genre_part = "combina com o perfil geral do usuario"

    stronger_signal = "perfil de genero do usuario no cluster" if content_score >= cluster_score else "comportamento do cluster"
    return f"Filme indicado porque {genre_part} e teve reforco pelo {stronger_signal} {cluster}."


def generate_recommendations(
    profiles: dict[int, dict[str, float]],
    user_clusters: dict[int, int],
    seen_by_user: dict[int, set[int]],
    movies: dict[int, dict[str, object]],
    allowed_movie_ids: list[int],
    cluster_movie_stats: dict[int, dict[int, dict[str, float | int]]],
    genres: list[str],
) -> dict[int, list[dict[str, object]]]:
    recommendations: dict[int, list[dict[str, object]]] = {}

    for user_id, profile in profiles.items():
        cluster = user_clusters[user_id]
        normalized_profile = normalize_vector(profile, genres)
        top_genres = rank_genres_with_scores(profile, 5)
        seen_movies = seen_by_user.get(user_id, set())
        scored_movies = []

        for movie_id in allowed_movie_ids:
            if movie_id in seen_movies or movie_id not in movies:
                continue

            movie = movies[movie_id]
            content_score = cosine_similarity(normalized_profile, movie["genre_vector"], genres)
            cluster_score = float(cluster_movie_stats.get(cluster, {}).get(movie_id, {}).get("score", 0.0))
            final_score = round((CONTENT_WEIGHT * content_score) + (CLUSTER_WEIGHT * cluster_score), 6)
            matched_genres = find_matched_genres(top_genres, movie["genres"])

            scored_movies.append(
                {
                    "movie_id": movie_id,
                    "title": movie["title"],
                    "year": movie["year"],
                    "genres": ", ".join(movie["genres"]),
                    "score": final_score,
                    "content_score": round(content_score, 6),
                    "cluster_score": round(cluster_score, 6),
                    "matched_genres": matched_genres,
                    "reason": build_recommendation_reason(matched_genres, cluster, content_score, cluster_score),
                }
            )

        scored_movies.sort(key=lambda item: (-float(item["score"]), str(item["title"])))
        recommendations[user_id] = scored_movies[:TOP_N]

    return recommendations


def evaluate_recommendations(
    recommendations: dict[int, list[dict[str, object]]],
    relevant_by_user: dict[int, set[int]],
    allowed_movie_ids: list[int],
) -> dict[str, float | int]:
    precision_values: list[float] = []
    recall_values: list[float] = []
    hit_count = 0
    recommended_unique: set[int] = set()
    users_evaluated = 0

    for user_id, relevant_movies in relevant_by_user.items():
        if not relevant_movies or user_id not in recommendations:
            continue

        recommended_ids = [int(item["movie_id"]) for item in recommendations[user_id]]
        if not recommended_ids:
            continue

        intersection = set(recommended_ids) & relevant_movies
        hit_size = len(intersection)

        precision_values.append(hit_size / TOP_N)
        recall_values.append(hit_size / len(relevant_movies))
        hit_count += 1 if hit_size > 0 else 0
        users_evaluated += 1
        recommended_unique.update(recommended_ids)

    precision_avg = average(precision_values)
    recall_avg = average(recall_values)
    f1 = (2 * precision_avg * recall_avg) / (precision_avg + recall_avg) if (precision_avg + recall_avg) else 0.0

    return {
        "precision_at_10": round(precision_avg, 4),
        "recall_at_10": round(recall_avg, 4),
        "f1_at_10": round(f1, 4),
        "hit_rate_at_10": round(hit_count / users_evaluated if users_evaluated else 0.0, 4),
        "coverage": round(len(recommended_unique) / max(1, len(allowed_movie_ids)), 4),
        "usuarios_avaliados": users_evaluated,
    }


def summarize_clusters(
    profiles: dict[int, dict[str, float]],
    user_clusters: dict[int, int],
    genres: list[str],
    cluster_movie_stats: dict[int, dict[int, dict[str, float | int]]],
    movies: dict[int, dict[str, object]],
) -> list[dict[str, object]]:
    cluster_profiles: dict[int, list[dict[str, float]]] = defaultdict(list)
    for user_id, profile in profiles.items():
        cluster_profiles[user_clusters[user_id]].append(profile)

    summary = []
    total_users = len(profiles)

    for cluster in sorted(cluster_profiles):
        items = cluster_profiles[cluster]
        genre_means = {genre: round(average([profile[genre] for profile in items]), 4) for genre in genres}
        top_genres = sorted(genre_means.items(), key=lambda item: (-item[1], item[0]))[:5]
        representative_movies = top_movies_for_cluster(cluster, cluster_movie_stats, movies)

        summary.append(
            {
                "cluster": cluster,
                "usuarios": len(items),
                "percentual_usuarios": round((len(items) / max(1, total_users)) * 100, 2),
                "top_generos": [{"genre": genre, "score": score} for genre, score in top_genres],
                "representative_movies": representative_movies,
            }
        )

    return summary


def top_movies_for_cluster(
    cluster: int,
    cluster_movie_stats: dict[int, dict[int, dict[str, float | int]]],
    movies: dict[int, dict[str, object]],
) -> list[dict[str, object]]:
    items = []
    for movie_id, stats in cluster_movie_stats.get(cluster, {}).items():
        movie = movies.get(movie_id)
        if movie is None:
            continue
        items.append(
            {
                "movie_id": movie_id,
                "title": movie["title"],
                "year": movie["year"],
                "genres": ", ".join(movie["genres"]),
                "score": stats["score"],
                "mean": stats["mean"],
                "count": stats["count"],
            }
        )

    items.sort(key=lambda item: (-float(item["score"]), -int(item["count"])))
    return items[:4]


def build_highlights(train_ratings: list[dict[str, object]], movies: dict[int, dict[str, object]]) -> dict[str, object]:
    genre_counts: dict[str, int] = defaultdict(int)
    movie_stats: dict[int, dict[str, float | int]] = defaultdict(dict)

    for rating in train_ratings:
        movie_id = int(rating["movie_id"])
        movie = movies.get(movie_id)
        if movie is None:
            continue

        for genre in movie["genres"]:
            genre_counts[genre] += 1

        movie_stats[movie_id]["sum"] = float(movie_stats[movie_id].get("sum", 0.0)) + float(rating["rating"])
        movie_stats[movie_id]["count"] = int(movie_stats[movie_id].get("count", 0)) + 1

    genre_total = sum(genre_counts.values())
    top_genres = []
    for genre, count in sorted(genre_counts.items(), key=lambda item: (-item[1], item[0]))[:6]:
        top_genres.append(
            {
                "genre": genre,
                "count": count,
                "percentual": round((count / max(1, genre_total)) * 100, 2),
            }
        )

    popular_movies = []
    for movie_id, stats in movie_stats.items():
        movie = movies[movie_id]
        popular_movies.append(
            {
                "movie_id": movie_id,
                "title": movie["title"],
                "year": movie["year"],
                "genres": ", ".join(movie["genres"]),
                "total_ratings": int(stats["count"]),
                "avg_rating": round(float(stats["sum"]) / int(stats["count"]), 4),
            }
        )

    popular_movies.sort(key=lambda item: (-int(item["total_ratings"]), -float(item["avg_rating"])))
    best_rated_popular = [movie for movie in popular_movies if int(movie["total_ratings"]) >= 50]
    best_rated_popular.sort(key=lambda item: (-float(item["avg_rating"]), -int(item["total_ratings"])))

    return {
        "top_generos_gerais": top_genres,
        "filmes_mais_avaliados": popular_movies[:6],
        "filmes_melhor_avaliados_populares": best_rated_popular[:6],
    }


def build_user_summaries(
    profiles: dict[int, dict[str, float]],
    user_clusters: dict[int, int],
    recommendations: dict[int, list[dict[str, object]]],
    user_rating_stats: dict[int, dict[str, float | int]],
) -> dict[int, dict[str, object]]:
    users = {}
    for user_id, profile in profiles.items():
        ranked_genres = rank_genres_with_scores(profile, 5)
        users[user_id] = {
            "cluster": user_clusters[user_id],
            "stats": user_rating_stats.get(
                user_id,
                {
                    "train_count": 0,
                    "test_count": 0,
                    "train_average": 0.0,
                    "relevant_test_count": 0,
                },
            ),
            "top_generos": [item["genre"] for item in ranked_genres],
            "profile_scores": ranked_genres,
            "recommendations": recommendations.get(user_id, []),
        }

    return dict(sorted(users.items()))


def average(values: list[float]) -> float:
    return sum(values) / len(values) if values else 0.0


def ensure_directories() -> None:
    PROCESSED_PATH.mkdir(parents=True, exist_ok=True)
    RESULTS_PATH.mkdir(parents=True, exist_ok=True)


def run_analysis() -> dict[str, object]:
    movies, genres = read_movies()
    ratings = read_ratings()
    filtered_ratings, allowed_movie_ids = filter_ratings(ratings)
    train, test = split_train_test(filtered_ratings)

    profiles = build_user_profiles(train, movies, genres)
    standardized, _, _ = standardize_profiles(profiles, genres)
    best_k, best_score, silhouette_scores = select_best_cluster_count(standardized)

    kmeans = KMeans(best_k)
    kmeans.fit(standardized)

    user_ids = sorted(profiles)
    user_clusters = {user_id: kmeans.labels[index] for index, user_id in enumerate(user_ids)}

    train_with_cluster = []
    for rating in train:
        row = dict(rating)
        row["cluster"] = user_clusters[int(rating["user_id"])]
        train_with_cluster.append(row)

    cluster_movie_stats = build_cluster_movie_stats(train_with_cluster)
    seen_by_user = build_seen_movies(train)
    relevant_by_user = build_relevant_movies(test)
    user_rating_stats = build_user_rating_stats(train, test, relevant_by_user)

    recommendations = generate_recommendations(
        profiles,
        user_clusters,
        seen_by_user,
        movies,
        allowed_movie_ids,
        cluster_movie_stats,
        genres,
    )

    metrics = evaluate_recommendations(recommendations, relevant_by_user, allowed_movie_ids)
    clusters = summarize_clusters(profiles, user_clusters, genres, cluster_movie_stats, movies)
    highlights = build_highlights(train, movies)
    users = build_user_summaries(profiles, user_clusters, recommendations, user_rating_stats)
    sample_user_id = next(iter(users))

    return {
        "generated_at": datetime.now().isoformat(),
        "dataset": {
            "fonte": "MovieLens Latest Small",
            "usuarios": len(profiles),
            "filmes_considerados": len(allowed_movie_ids),
            "avaliacoes_treino": len(train),
            "avaliacoes_teste": len(test),
            "media_avaliacao_treino": round(average([float(item["rating"]) for item in train]), 4),
            "media_avaliacao_teste": round(average([float(item["rating"]) for item in test]), 4),
            "media_avaliacoes_por_usuario": round(len(train) / max(1, len(profiles)), 2),
            "filtro_minimo_usuario": MIN_USER_RATINGS,
            "filtro_minimo_filme": MIN_MOVIE_RATINGS,
        },
        "model": {
            "abordagem": "Conexionista com agrupamento K-Means e recomendacao hibrida por genero",
            "execucao_academica": "Python compativel com Google Colab",
            "melhor_k": best_k,
            "silhouette_por_k": silhouette_scores,
            "silhouette_final": round(best_score, 4),
            "top_n": TOP_N,
            "pesos": {
                "conteudo": CONTENT_WEIGHT,
                "cluster": CLUSTER_WEIGHT,
            },
        },
        "metrics": metrics,
        "highlights": highlights,
        "clusters": clusters,
        "users": users,
        "sample_user_id": sample_user_id,
    }


def save_outputs(analysis: dict[str, object]) -> None:
    analysis_path = PROCESSED_PATH / "analysis_python.json"
    metrics_path = RESULTS_PATH / "metricas_python.json"
    summary_path = RESULTS_PATH / "resumo_modelo_python.json"
    sample_path = RESULTS_PATH / "recomendacoes_usuario_exemplo_python.json"

    analysis_path.write_text(json.dumps(analysis, indent=2, ensure_ascii=False), encoding="utf-8")
    metrics_path.write_text(json.dumps(analysis["metrics"], indent=2, ensure_ascii=False), encoding="utf-8")
    summary_payload = {
        "dataset": analysis["dataset"],
        "model": analysis["model"],
        "metrics": analysis["metrics"],
        "clusters": analysis["clusters"],
    }
    summary_path.write_text(json.dumps(summary_payload, indent=2, ensure_ascii=False), encoding="utf-8")
    sample_payload = {
        "user_id": analysis["sample_user_id"],
        "user": analysis["users"][analysis["sample_user_id"]],
        "recommendations": analysis["users"][analysis["sample_user_id"]]["recommendations"],
    }
    sample_path.write_text(json.dumps(sample_payload, indent=2, ensure_ascii=False), encoding="utf-8")


def main() -> None:
    ensure_directories()
    analysis = run_analysis()
    save_outputs(analysis)

    print("Analise Python/Colab gerada com sucesso.")
    print(f"Usuarios processados: {analysis['dataset']['usuarios']}")
    print(f"Filmes considerados: {analysis['dataset']['filmes_considerados']}")
    print(f"Melhor k: {analysis['model']['melhor_k']}")
    print(f"Silhouette final: {analysis['model']['silhouette_final']}")
    print(f"Precision@10: {analysis['metrics']['precision_at_10']}")
    print(f"Recall@10: {analysis['metrics']['recall_at_10']}")
    print(f"F1@10: {analysis['metrics']['f1_at_10']}")
    print(f"Hit Rate@10: {analysis['metrics']['hit_rate_at_10']}")
    print(f"Coverage: {analysis['metrics']['coverage']}")


if __name__ == "__main__":
    main()
