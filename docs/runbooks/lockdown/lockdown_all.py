#!/usr/bin/env python3

import argparse
import sys

import boto3
from botocore.exceptions import ClientError

from dynamodb_lockdown import DynamoDBLockdown
from iam_lockdown import IamLockdown
from s3_lockdown import S3Lockdown
from secrets_lockdown import SecretsLockdown

REGIONS = ("eu-west-1", "eu-west-2")
FAILURE_TYPES = (ClientError, ValueError)


def record_failure(failures: list[str], message: str, execute: bool) -> None:
    if execute:
        print(f"  FAILED: {message}")
    else:
        print(f"  FAILED preview: {message}")
    failures.append(message)


def lock_iam(iam: IamLockdown, roles: list[str], failures: list[str]) -> None:
    for role in roles:
        try:
            failed_roles = iam.lock([role])
        except FAILURE_TYPES as err:
            record_failure(failures, f"IAM {role}: {err}", iam.execute)
            continue
        for failed_role in failed_roles:
            record_failure(failures, f"IAM {failed_role}: action failed", iam.execute)


def lock_s3(s3: S3Lockdown, buckets: list[str], failures: list[str]) -> None:
    for bucket in buckets:
        try:
            s3.lock(bucket)
        except FAILURE_TYPES as err:
            record_failure(failures, f"S3 {bucket}: {err}", s3.execute)


def lock_dynamodb(dynamodb: DynamoDBLockdown, tables: list[str], failures: list[str]) -> None:
    for table in tables:
        try:
            dynamodb.lock(table)
        except FAILURE_TYPES as err:
            record_failure(failures, f"DynamoDB ({dynamodb.region}) {table}: {err}", dynamodb.execute)


def lock_secrets(secrets: SecretsLockdown, arns: list[str], failures: list[str]) -> None:
    for arn in arns:
        try:
            secrets.lock(arn)
        except FAILURE_TYPES as err:
            record_failure(failures, f"Secrets Manager ({secrets.region}) {arn}: {err}", secrets.execute)


def preview_iam(failures: list[str]) -> tuple[IamLockdown, list[str]] | None:
    print("\nIAM")
    try:
        iam = IamLockdown(execute=False, environment=None)
        roles = [role["RoleName"] for role in iam.list_roles(None)]
    except FAILURE_TYPES as err:
        record_failure(failures, f"IAM role discovery: {err}", False)
        return None

    if not roles:
        print("  No roles found")
    lock_iam(iam, roles, failures)
    return iam, roles


def preview_s3(failures: list[str]) -> tuple[S3Lockdown, list[str]] | None:
    print("\nS3")
    try:
        s3 = S3Lockdown(execute=False, environment=None)
        buckets = s3.list_buckets(None, [])
    except FAILURE_TYPES as err:
        record_failure(failures, f"S3 bucket discovery: {err}", False)
        return None

    if not buckets:
        print("  No buckets found")
    lock_s3(s3, buckets, failures)
    return s3, buckets


def preview_dynamodb(
    role_arn: str | None, failures: list[str]
) -> list[tuple[DynamoDBLockdown, list[str]]]:
    plans = []
    for region in REGIONS:
        print(f"\nDynamoDB ({region})")
        if role_arn is None:
            continue
        try:
            dynamodb = DynamoDBLockdown(region, False, None, role_arn)
            tables = dynamodb.list_resources(None, [])
        except FAILURE_TYPES as err:
            record_failure(failures, f"DynamoDB ({region}) table discovery: {err}", False)
            continue

        if not tables:
            print("  No tables found")
        lock_dynamodb(dynamodb, tables, failures)
        plans.append((dynamodb, tables))
    return plans


def preview_secrets(
    role_arn: str | None, failures: list[str]
) -> list[tuple[SecretsLockdown, list[str]]]:
    plans = []
    for region in REGIONS:
        print(f"\nSecrets Manager ({region})")
        if role_arn is None:
            continue
        try:
            secrets = SecretsLockdown(region, False, None, role_arn)
            arns = [secret["ARN"] for secret in secrets.list_secrets(None, [])]
        except FAILURE_TYPES as err:
            record_failure(failures, f"Secrets Manager ({region}) secret discovery: {err}", False)
            continue

        if not arns:
            print("  No secrets found")
        lock_secrets(secrets, arns, failures)
        plans.append((secrets, arns))
    return plans


def run(execute: bool = False) -> int:
    identity = boto3.client("sts", region_name="eu-west-1").get_caller_identity()
    print(f"Account: {identity['Account']}")
    print(f"Caller:  {identity['Arn']}")
    print("\nPreviewing IAM and data resource lockdown; no changes will be made yet.")

    preview_failures: list[str] = []
    iam_plan = preview_iam(preview_failures)
    s3_plan = preview_s3(preview_failures)
    try:
        role_arn = boto3.client("iam").get_role(RoleName="breakglass")["Role"]["Arn"]
    except FAILURE_TYPES as err:
        record_failure(preview_failures, f"Breakglass role lookup for DynamoDB and Secrets Manager: {err}", False)
        role_arn = None
    dynamodb_plans = preview_dynamodb(role_arn, preview_failures)
    secrets_plans = preview_secrets(role_arn, preview_failures)

    if preview_failures or iam_plan is None or s3_plan is None:
        print(f"\nPreview failed ({len(preview_failures)} issue(s)); no changes were made:")
        for failure in preview_failures:
            print(f"  - {failure}")
        return 1

    if not execute:
        print("\nDry run complete; no changes were made.")
        return 0

    expected = f"LOCKDOWN {identity['Account']}"
    try:
        confirmation = input(f"\nType '{expected}' to apply this lockdown: ").strip()
    except EOFError:
        confirmation = ""
    if confirmation != expected:
        print("Confirmation did not match; no changes were made.")
        return 1

    failures: list[str] = []
    iam, roles = iam_plan
    iam.execute = True
    lock_iam(iam, roles, failures)
    s3, buckets = s3_plan
    s3.execute = True
    lock_s3(s3, buckets, failures)
    for dynamodb, tables in dynamodb_plans:
        dynamodb.execute = True
        lock_dynamodb(dynamodb, tables, failures)
    for secrets, arns in secrets_plans:
        secrets.execute = True
        lock_secrets(secrets, arns, failures)
    if failures:
        print(f"\nLockdown finished with {len(failures)} failure(s):")
        for failure in failures:
            print(f"  - {failure}")
        return 1

    print("\nLockdown completed.")
    return 0


def main() -> None:
    parser = argparse.ArgumentParser(
        description="Preview and lock down IAM, S3, DynamoDB and Secrets Manager."
    )
    parser.add_argument(
        "--execute",
        action="store_true",
        help="Apply the previewed changes after one confirmation.",
    )
    args = parser.parse_args()
    sys.exit(run(execute=args.execute))


if __name__ == "__main__":
    main()
