# Contributing to Dreeve

Thanks for wanting to help make Dreeve better! Dreeve is maintained in spare time, so please read this before you
start writing code. It saves us both time.

## Open an issue first

**Please open an issue and wait for a go-ahead before you start on a pull request.**

Every feature has to be maintained long after it is merged, and it has to fit the rest of the app. An issue lets us
agree on _whether_ something should be built and _how_, before you spend time on it. It may turn out that
the feature already exists, that there's a simpler way, or that it's not a direction Dreeve is going in.

Pull requests for new features or bigger changes that were not discussed first will most likely be closed. That is
not because the idea is bad: we just aren't ready to take it on in that shape, and we hate to see work thrown away.

Pull requests with tool-generated refactors (Rector, rustor, PHP-CS-Fixer, …) are closed automatically. If you think
a rule is worth having, open an issue to propose adding it to our Rector or PHP-CS-Fixer config instead.

You don't need an issue for:

- typos and small fixes in the documentation;
- small, obvious bug fixes;
- translations of existing strings.

[Open an issue](https://github.com/dreeveapp/dreeve/issues/new/choose) · [Join the Discord](https://discord.gg/p4zpZyCHNc)

## Code quality

We take pride in how Dreeve's code is structured, and we want to keep it that way. Code that works is not enough to
get merged. It also has to be readable, tested and maintainable.

Before you write something new, look at how the codebase already solves a similar problem and follow that structure.
Keep your changes as small and simple as the problem allows.

You're welcome to use AI tools, we do so as well, but you are responsible for what you submit. Review and test your
changes, make sure you can explain them. Pull requests with unreviewed AI output will be closed.

## Working on a pull request

1. Fork the repository and set up your
   [local development environment](https://docs.dreeve.app/development/local-development/).
2. Keep the pull request focused on one issue. Unrelated refactors or style changes make a pull request harder to
   review.
3. Add or update tests for the behaviour you change.
4. Make sure everything passes before you push:

   ```bash
   > make csfix
   > make phpstan
   > make paratest
   > make rector
   ```

5. Don't edit `CHANGELOG.md`, it is updated when a release is made.
6. Fill in the pull request template and link the issue it fixes (`Fixes #123`).

## Code of conduct

By contributing, you agree to follow our [code of conduct](CODE_OF_CONDUCT.md).
