// Decides whether production lags behind and, if so, dispatches the deploy workflow. Run from
// nightly-rebuild.yml through actions/github-script, which passes in its github/context/core/exec.
//
// Two ways to fall behind without anyone noticing:
//   - main moved but no deploy ran: a merge by github-actions[bot] (Dependabot auto-merge) starts
//     no workflow, so the last successful deploy run is for an older commit;
//   - the base image moved under its floating tag (php8.4-trixie gets every PHP patch release), so
//     the layers :main was built on are no longer the layers that tag points at.
// Neither leaves a trace in the repository, which is why this compares against the outside world.
import { readFile } from 'node:fs/promises';

export default async function nightlyRebuild({ github, context, core, exec }, { workflow, image, dockerfile }) {
    const { owner, repo } = context.repo;
    // A scheduled run checks out the default branch, so this is the tip of main.
    const sha = context.sha;

    const { data: { workflow_runs: runs } } = await github.rest.actions.listWorkflowRuns({
        owner,
        repo,
        workflow_id: workflow,
        branch: 'main',
        per_page: 50,
    });
    // Pull request runs carry branch=main only when the PR comes from main itself; they never deploy.
    const mainRuns = runs.filter((run) => ['push', 'workflow_dispatch'].includes(run.event));

    if (mainRuns.some((run) => run.status !== 'completed' && run.head_sha === sha)) {
        core.notice(`A ${workflow} run for ${sha.slice(0, 7)} is already underway, nothing to do.`);
        return;
    }

    const reasons = [];

    const lastSuccess = mainRuns.find((run) => run.conclusion === 'success');
    if (!lastSuccess) {
        reasons.push(`no successful ${workflow} run on main among the last ${runs.length}`);
    } else if (lastSuccess.head_sha !== sha) {
        reasons.push(`main is at ${sha.slice(0, 7)}, the last successful deploy was ${lastSuccess.head_sha.slice(0, 7)}`);
    }

    const base = await finalBaseImage(dockerfile);
    const [baseLayers, imageLayers] = await Promise.all([layers(exec, base), layers(exec, image)]);
    // An image is built on its base when it starts with exactly the base's layers.
    if (!baseLayers.every((layer, i) => imageLayers[i] === layer)) {
        reasons.push(`${base} has moved since ${image} was built`);
    }

    if (reasons.length === 0) {
        core.notice(`${image} is current with main and ${base}, skipping the rebuild.`);
        return;
    }

    for (const reason of reasons) {
        core.notice(reason);
    }
    await github.rest.actions.createWorkflowDispatch({ owner, repo, workflow_id: workflow, ref: 'main' });
    core.notice(`Dispatched ${workflow} on main.`);
}

// The image the last stage starts from, which is what ships. Earlier stages (node builds, composer)
// only produce files that are copied out of them.
async function finalBaseImage(path) {
    const stages = [];
    for (const line of (await readFile(path, 'utf8')).split('\n')) {
        const match = line.match(/^\s*FROM\s+(?:--platform=\S+\s+)?(\S+)(?:\s+AS\s+(\S+))?/i);
        if (match) {
            stages.push({ image: match[1], alias: match[2]?.toLowerCase() });
        }
    }
    if (stages.length === 0) {
        throw new Error(`${path} has no FROM line`);
    }

    const { image } = stages.at(-1);
    // A final stage built on an earlier one would need that stage's base resolved instead; none of
    // the apps do this today, so refuse loudly rather than compare against the wrong image.
    if (stages.some((stage) => stage.alias === image.toLowerCase())) {
        throw new Error(`the final stage of ${path} builds on stage "${image}", not on an image`);
    }

    return image;
}

async function layers(exec, ref) {
    const { stdout } = await exec.getExecOutput(
        'docker',
        ['buildx', 'imagetools', 'inspect', ref, '--format', '{{json .Image}}'],
        { silent: true },
    );
    const parsed = JSON.parse(stdout);
    // A multi-platform index comes back as a map keyed by platform, a single image as its config.
    const config = parsed.rootfs ? parsed : parsed['linux/amd64'];
    if (!config?.rootfs?.diff_ids) {
        throw new Error(`no linux/amd64 image found for ${ref}`);
    }

    return config.rootfs.diff_ids;
}
