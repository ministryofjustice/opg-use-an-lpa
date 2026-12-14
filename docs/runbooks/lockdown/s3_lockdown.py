#!/usr/bin/env python3

import argparse
import json
import sys

import boto3
from botocore.exceptions import ClientError

from common import confirm_account

LOCKDOWN_SID = "EmergencyLockdown"
BREAKGLASS_ROLE = "breakglass"
ENVIRONMENT_TAG = "environment-name"


class S3Lockdown:
    def __init__(self, execute: bool, environment: str | None) -> None:
        self.execute = execute
        self.environment = environment
        self.s3 = boto3.client("s3")
        self.clients = {}

        # Look up the real ARN so a non-root role path still matches aws:PrincipalArn
        role = boto3.client("iam").get_role(RoleName=BREAKGLASS_ROLE)
        self.breakglass_arn = role["Role"]["Arn"]

    def get_client(self, bucket: str):
        region = self.s3.get_bucket_location(Bucket=bucket)["LocationConstraint"]
        if not region:
            region = "us-east-1"

        if region not in self.clients:
            self.clients[region] = boto3.client("s3", region_name=region)
        return self.clients[region]

    def list_buckets(self, buckets: list[str] | None, exclude: list[str]) -> list[str]:
        if not buckets:
            buckets = []
            for page in self.s3.get_paginator("list_buckets").paginate():
                for bucket in page["Buckets"]:
                    buckets.append(bucket["Name"])

        result = []
        for bucket in buckets:
            if bucket in exclude:
                continue
            if self.environment and self.get_environment_tag(bucket) != self.environment:
                continue
            result.append(bucket)

        return sorted(result)

    def get_environment_tag(self, bucket: str) -> str | None:
        try:
            tags = self.get_client(bucket).get_bucket_tagging(Bucket=bucket)["TagSet"]
        except ClientError as err:
            if err.response["Error"]["Code"] != "NoSuchTagSet":
                raise
            return None

        for tag in tags:
            if tag["Key"] == ENVIRONMENT_TAG:
                return tag["Value"]
        return None

    def lockdown_statement(self, bucket: str) -> dict:
        return {
            "Sid": LOCKDOWN_SID,
            "Effect": "Deny",
            "Principal": "*",
            "Action": "s3:*",
            "Resource": [f"arn:aws:s3:::{bucket}", f"arn:aws:s3:::{bucket}/*"],
            "Condition": {"ArnNotEquals": {"aws:PrincipalArn": self.breakglass_arn}},
        }

    def get_policy(self, client, bucket: str) -> dict:
        try:
            policy = json.loads(client.get_bucket_policy(Bucket=bucket)["Policy"])
        except ClientError as err:
            if err.response["Error"]["Code"] != "NoSuchBucketPolicy":
                raise
            policy = {"Version": "2012-10-17", "Statement": []}

        if isinstance(policy["Statement"], dict):
            policy["Statement"] = [policy["Statement"]]

        return policy

    def without_lockdown(self, policy: dict) -> list[dict]:
        return [s for s in policy["Statement"] if s.get("Sid") != LOCKDOWN_SID]

    def is_locked(self, policy: dict) -> bool:
        for statement in policy["Statement"]:
            if statement.get("Sid") == LOCKDOWN_SID:
                return True
        return False

    def report(self, buckets: list[str]) -> None:
        for bucket in buckets:
            try:
                policy = self.get_policy(self.get_client(bucket), bucket)
                if self.is_locked(policy):
                    state = "LOCKED"
                else:
                    state = "OPEN"
            except ClientError as err:
                state = f"ERROR ({err.response['Error']['Code']})"

            print(f"{state:10} {bucket}")

    def lock(self, bucket: str) -> None:
        client = self.get_client(bucket)
        policy = self.get_policy(client, bucket)
        policy["Statement"] = self.without_lockdown(policy)
        policy["Statement"].append(self.lockdown_statement(bucket))

        print(f"LOCK   {bucket}")

        if self.execute:
            client.put_bucket_policy(
                Bucket=bucket,
                Policy=json.dumps(policy),
                ConfirmRemoveSelfBucketAccess=False,
            )

    def unlock(self, bucket: str) -> None:
        client = self.get_client(bucket)
        policy = self.get_policy(client, bucket)

        if not self.is_locked(policy):
            return

        print(f"UNLOCK {bucket}")

        if not self.execute:
            return

        remaining = self.without_lockdown(policy)
        if remaining:
            policy["Statement"] = remaining
            client.put_bucket_policy(Bucket=bucket, Policy=json.dumps(policy))
        else:
            client.delete_bucket_policy(Bucket=bucket)


def main() -> None:
    parser = argparse.ArgumentParser(
        description="Add (or remove) a deny-all-except-breakglass statement on S3 bucket policies.",
    )
    parser.add_argument("command", choices=["report", "lock", "unlock"])
    parser.add_argument(
        "--buckets",
        nargs="+",
        help="Only act on these buckets (default: every bucket in the account)",
    )
    parser.add_argument(
        "--exclude",
        nargs="+",
        default=[],
        help="Buckets to skip",
    )
    parser.add_argument(
        "--environment",
        help=f"Only act on buckets tagged {ENVIRONMENT_TAG}=<value>",
    )
    parser.add_argument(
        "--execute",
        action="store_true",
        help="Make changes. Without this flag the script is a dry run.",
    )
    args = parser.parse_args()
    confirm_account(args.execute)

    lockdown = S3Lockdown(execute=args.execute, environment=args.environment)
    buckets = lockdown.list_buckets(args.buckets, args.exclude)

    if args.command == "report":
        lockdown.report(buckets)
        return

    if not args.execute:
        print("DRY RUN - no changes will be made (pass --execute to apply)\n")

    failures = []

    for bucket in buckets:
        try:
            if args.command == "lock":
                lockdown.lock(bucket)
            else:
                lockdown.unlock(bucket)
        except ClientError as err:
            print(f"  FAILED {bucket}: {err}")
            failures.append(bucket)

    if failures:
        print(f"\n{len(failures)} bucket(s) failed: {', '.join(failures)}")
        sys.exit(1)


if __name__ == "__main__":
    main()
