<?php

namespace AtomFramework\Contracts;

/**
 * What another plugin may ask of the ingest pipeline.
 *
 * ahgIngestPlugin owns the ingest_* tables and implements this; it registers its
 * implementation with \AtomFramework\Services\IngestGateway in its plugin
 * configuration. Callers (for example ahgSharePointPlugin) reach ingest only
 * through IngestGateway::get(), never through ingest classes or tables.
 */
interface IngestGatewayInterface
{
    /**
     * Create an ingest session. $config takes the wizard's keys (title, sector,
     * standard, repository_id, parent_id, parent_placement, output_*, process_*)
     * plus the provenance keys source, source_id and source_metadata (array).
     *
     * @return int session id
     */
    public function createSession(int $userId, array $config): int;

    public function getSession(int $sessionId): ?object;

    /** Update session columns, e.g. source, source_id, source_metadata (JSON string). */
    public function updateSession(int $sessionId, array $data): void;

    /** Set the wizard step: configure, upload, map, validate, preview, commit. */
    public function setStatus(int $sessionId, string $status): void;

    /**
     * Register a file already on disk. Keys: path (required), file_type
     * (default 'sharepoint'), original_name, mime_type, size, sidecar (array).
     * For file_type 'sharepoint' the sidecar key sp_list_item_fields becomes the
     * row's metadata when rows are parsed.
     *
     * @return int ingest_file id
     */
    public function addFile(int $sessionId, array $file): int;

    /** Rebuild the session's rows from its files. Returns the row count. */
    public function parseRows(int $sessionId): int;

    /**
     * Start (or return the existing) commit job for the session. With $runNow the
     * job runs in this process before returning (CLI and queue callers); without
     * it the job is started in the background.
     *
     * @return int job id
     */
    public function startJob(int $sessionId, bool $runNow = false): int;

    /** The job row (status, total_rows, processed_rows, error_count, ...), or null. */
    public function getJob(int $jobId): ?object;

    /** @return int[] ids of the records a job created so far */
    public function createdRecordIds(int $jobId): array;

    /** @return string[] the field names rows may map to for a descriptive standard */
    public function targetFields(string $standard = 'isadg'): array;

    /** The ingest work folder (or a sub folder of it), created if missing. */
    public function workDir(string $sub = ''): string;
}
