# Emergency Lockdown

Scripts to quickly cut access to Use an LPA data stores and IAM roles in an account.

Use [account lockdown](#account-lockdown) to lock IAM, S3, DynamoDB and Secrets Manager at once, or use the individual scripts below to lock services one at a time. KMS is a separate step.

Each individual service script:

- has `report`, `lock` and `unlock` commands
- is a **dry run unless `--execute` is passed**, and with `--execute` asks you to type `execute` before it makes any changes
- prints the account ID and caller ARN on every run and asks you to type `yes` to confirm it's the intended account
- accepts `--environment <name>` to only act on resources tagged `environment-name=<name>`
- must be run as the `breakglass` role in the target account when making changes

## Prerequisites

- Install `uv` and run `uv sync` from this directory. Run the commands from this directory.
- Breakglass access, with aws-vault setup using [aws-vault-assumable-roles](../aws-vault-assumable-roles.md)

```shell
cd docs/runbooks/lockdown
uv sync
```

## Account lockdown

Locks IAM roles and S3 buckets across the account, and DynamoDB tables and Secrets Manager secrets in `eu-west-1` and `eu-west-2`. **It does not disable KMS keys.** If the incident requires this, use the [KMS script](#kms) separately.

KMS is separate because disabling keys can disrupt recovery, and the script does not record which keys were already disabled.

The script has no resource, environment or region filters. To exclude resources, use the individual scripts below instead.

### 1. Check the account and preview

Run as the `breakglass` role in the target account:

```shell
aws-vault exec <profile> -- uv run python ./lockdown_all.py
```

Check the account ID and caller ARN in the output. **This is a dry run: no lockdown changes are made.** A preview error means the full scope could not be checked; resolve it before proceeding.

### 2. Lock down the account

Only proceed if the account, caller and preview are correct:

```shell
aws-vault exec <profile> -- uv run python ./lockdown_all.py --execute
```

The script previews again. If the preview succeeds, it asks you to type `LOCKDOWN <account-id>` using the displayed account ID. **To cancel, press Enter without typing it.** A preview failure prevents any changes.

### 3. Check the result and restore

Review the output for failures. The script continues after handled resource failures; it does not roll back successful changes. If it reports failures, the account may be only partly locked down.

To restore access, follow [Restoring](#restoring).

## IAM

Attaches an inline `EmergencyLockdown` policy that denies `*` on `*` to every role apart from:

- `breakglass`
- service-linked roles (`/aws-service-role/`)
- SSO-reserved roles (`/aws-reserved/`)

```shell
aws-vault exec <profile> -- uv run python ./iam_lockdown.py report
aws-vault exec <profile> -- uv run python ./iam_lockdown.py lock --execute
aws-vault exec <profile> -- uv run python ./iam_lockdown.py lock --roles some-role --execute
aws-vault exec <profile> -- uv run python ./iam_lockdown.py unlock --execute
```

## S3

Adds a `Deny s3:*` statement (Sid `EmergencyLockdown`) to each bucket policy for everyone except `breakglass`.
Other existing statements are kept. Changing the bucket policy is blocked too, so only breakglass (or the account root user) can undo it.

```shell
aws-vault exec <profile> -- uv run python ./s3_lockdown.py report
aws-vault exec <profile> -- uv run python ./s3_lockdown.py lock --execute
aws-vault exec <profile> -- uv run python ./s3_lockdown.py lock --buckets bucket-a bucket-b --execute
aws-vault exec <profile> -- uv run python ./s3_lockdown.py lock --exclude some-log-bucket --execute
aws-vault exec <profile> -- uv run python ./s3_lockdown.py unlock --execute
```

This also blocks AWS services that read from or write to the buckets, such as ALB and CloudTrail log delivery, S3 replication and AWS Backup. Use `--exclude` for any log buckets that need to keep receiving logs.

## DynamoDB

Adds a `Deny dynamodb:*` statement (Sid `EmergencyLockdown`) to each table policy for everyone except `breakglass` in `eu-west-1` and `eu-west-2` (override with `--regions`).
Other existing statements are kept. This does not block access to existing backups.

```shell
aws-vault exec <profile> -- uv run python ./dynamodb_lockdown.py report
aws-vault exec <profile> -- uv run python ./dynamodb_lockdown.py lock
aws-vault exec <profile> -- uv run python ./dynamodb_lockdown.py lock --tables <table-name> --execute
aws-vault exec <profile> -- uv run python ./dynamodb_lockdown.py unlock --execute
```

## Secrets Manager

Adds a `Deny secretsmanager:*` statement (Sid `EmergencyLockdown`) to each secret policy for everyone except `breakglass` in `eu-west-1` and `eu-west-2` (override with `--regions`).
Other existing statements are kept. Policy changes may also propagate to replicas in other regions.

```shell
aws-vault exec <profile> -- uv run python ./secrets_lockdown.py report
aws-vault exec <profile> -- uv run python ./secrets_lockdown.py lock
aws-vault exec <profile> -- uv run python ./secrets_lockdown.py lock --secrets <secret-name> --execute
aws-vault exec <profile> -- uv run python ./secrets_lockdown.py unlock --execute
```

## KMS

Disables every enabled customer-managed key in `eu-west-1` and `eu-west-2`. Anything encrypted with a disabled key, such as S3 objects or secrets, can't be decrypted until the key is re-enabled. AWS-managed keys (`aws/*`) can't be disabled, so anything encrypted with them isn't covered.

```shell
aws-vault exec <profile> -- uv run python ./kms_lockdown.py report
aws-vault exec <profile> -- uv run python ./kms_lockdown.py lock --execute
aws-vault exec <profile> -- uv run python ./kms_lockdown.py lock --keys alias/some-key --execute
aws-vault exec <profile> -- uv run python ./kms_lockdown.py lock --exclude alias/backup-key --execute
aws-vault exec <profile> -- uv run python ./kms_lockdown.py unlock --execute
```

- `--keys` and `--exclude` accept key IDs, key ARNs or alias names.
- `unlock` re-enables every disabled customer-managed key in scope, including any that were disabled before the lockdown. Run `report` before locking to note which keys are already disabled, then pass only the ones you locked to `unlock --keys`.
- Disabling keys used by AWS Backup or log delivery stops backups and logging too. Use `--exclude` to keep them running.

## Restoring

Run the `unlock` commands as breakglass, using the same resource and region filters as the lockdown:

1. `iam_lockdown.py unlock --execute`
2. `s3_lockdown.py unlock --execute`
3. `dynamodb_lockdown.py unlock --execute`
4. `secrets_lockdown.py unlock --execute`
5. `kms_lockdown.py unlock --keys <locked keys> --execute`
