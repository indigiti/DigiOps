<?php
declare(strict_types=1);

namespace DigiOps\GitHub;

final class DeploymentCandidateSelector
{
    public static function candidateBranch(array $project, ?string $requested = null): string
    {
        $source = (string)($project['branch'] ?? 'main');
        $requested = trim((string)$requested);
        if ($requested === '' || $requested === $source) return $source;

        $environment = strtolower(trim((string)($project['environment'] ?? '')));
        if (!in_array($environment, ['stage', 'staging'], true)) {
            throw new \RuntimeException('DEPLOY_STAGING_TARGET_REQUIRED');
        }
        if (strlen($requested) > 160
            || !preg_match('#^(staging/[A-Za-z0-9._/-]+|fix/staging-[A-Za-z0-9._/-]+)$#D', $requested)
            || str_contains($requested, '..') || str_contains($requested, '//')
            || str_ends_with($requested, '/') || str_ends_with($requested, '.')) {
            throw new \RuntimeException('DEPLOY_STAGING_BRANCH_INVALID');
        }
        return $requested;
    }

    public static function assertRunBranch(array $run, string $selectedBranch): void
    {
        if ((string)($run['head_branch'] ?? '') !== $selectedBranch) {
            throw new \RuntimeException('DEPLOY_WORKFLOW_BRANCH_MISMATCH');
        }
    }
    public static function reconcileRuns(array $filtered,array $recent,string $branch,string $repo,string $headSha=''): array
    {
        $byId=[];
        foreach(array_merge($filtered,$recent) as $run) {
            if (!is_array($run) || ($run['head_branch']??'')!==$branch) continue;
            $headRepo=(string)($run['head_repository']['full_name']??'');
            if ($headRepo!=='' && strcasecmp($headRepo,$repo)!==0) continue;
            $id=(int)($run['id']??0);
            if ($id<=0) continue;
            $previous=$byId[$id]??null;
            if ($previous!==null && strcmp((string)($previous['updated_at']??''),(string)($run['updated_at']??''))>0) continue;
            $byId[$id]=$run;
        }
        $runs=array_values($byId);
        usort($runs,static function(array $a,array $b) use($headSha): int {
            $aHead=$headSha!==''&&($a['head_sha']??'')===$headSha;
            $bHead=$headSha!==''&&($b['head_sha']??'')===$headSha;
            return ((int)$bHead<=>(int)$aHead)
                ?: strcmp((string)($b['created_at']??''),(string)($a['created_at']??''))
                ?: ((int)$b['id']<=>(int)$a['id']);
        });
        return $runs;
    }

    public static function assertTrustedRun(array $run,array $project,string $branch): void
    {
        self::assertRunBranch($run,$branch);
        $repo=(string)($project['repo']??'');
        $headRepo=(string)($run['head_repository']['full_name']??'');
        $runRepo=(string)($run['repository']['full_name']??'');
        if($repo==='' || strcasecmp($repo,$headRepo)!==0 || strcasecmp($repo,$runRepo)!==0) {
            throw new \RuntimeException('DEPLOY_WORKFLOW_REPOSITORY_MISMATCH');
        }
        $events=['push','schedule','workflow_dispatch','workflow_run'];
        if(in_array(strtolower((string)($project['environment']??'')),['stage','staging'],true)
            && $branch!==($project['branch']??'main')) $events[]='pull_request';
        if(!in_array((string)($run['event']??''),$events,true)) throw new \RuntimeException('DEPLOY_WORKFLOW_EVENT_NOT_ALLOWED');
        $workflow=(int)($project['trustedWorkflowId']??0);
        if($workflow>0 && (int)($run['workflow_id']??0)!==$workflow) throw new \RuntimeException('DEPLOY_WORKFLOW_NOT_TRUSTED');
    }

    public static function trustedRuns(array $runs,array $project,string $branch): array
    {
        return array_values(array_filter($runs,static function($run) use($project,$branch):bool {
            if(!is_array($run)) return false;
            try {self::assertTrustedRun($run,$project,$branch);return true;}
            catch(\RuntimeException $e){return false;}
        }));
    }

    public static function assertDigest(array $artifact): string
    {
        $digest=strtolower(trim((string)($artifact['digest']??'')));
        if(!preg_match('/^sha256:[a-f0-9]{64}$/D',$digest)) throw new \RuntimeException('DEPLOY_ARTIFACT_DIGEST_REQUIRED');
        return $digest;
    }

    public static function exactArtifact(array $artifacts, string $wanted, ?int $artifactId = null, bool $requireDigest = false): ?array
    {
        $wanted=trim($wanted) ?: 'digiops-release';
        foreach ($artifacts as $artifact) {
            if (!is_array($artifact)) continue;
            if (($artifact['expired']??false) === true) continue;
            if ((string)($artifact['name']??'') !== $wanted) continue;
            if ($artifactId !== null && (int)($artifact['id']??0) !== $artifactId) continue;
            if($requireDigest) {
                try {self::assertDigest($artifact);} catch(\RuntimeException $e){continue;}
            }
            return $artifact;
        }
        return null;
    }

    public static function find(array $workflowRuns, callable $artifactLoader, string $wanted, bool $requireDigest = false): array
    {
        $wanted=trim($wanted) ?: 'digiops-release';
        $successful=0;
        $latestSuccessful=null;

        foreach ($workflowRuns as $run) {
            if (!is_array($run)) continue;
            if (($run['status']??'') !== 'completed' || ($run['conclusion']??'') !== 'success') continue;
            $successful++;
            if ($latestSuccessful===null) $latestSuccessful=$run;

            $runId=(int)($run['id']??0);
            if ($runId<=0) continue;
            $payload=$artifactLoader($runId);
            $artifacts=is_array($payload) ? ($payload['artifacts']??$payload) : [];
            if (!is_array($artifacts)) $artifacts=[];
            $artifact=self::exactArtifact($artifacts,$wanted,null,$requireDigest);
            if ($artifact!==null) {
                return [
                    'run'=>$run,
                    'artifact'=>$artifact,
                    'artifacts'=>$artifacts,
                    'match'=>'configured-name',
                    'successfulRunsChecked'=>$successful,
                    'latestSuccessfulRun'=>$latestSuccessful,
                ];
            }
        }

        return [
            'run'=>null,
            'artifact'=>null,
            'artifacts'=>[],
            'match'=>'none',
            'successfulRunsChecked'=>$successful,
            'latestSuccessfulRun'=>$latestSuccessful,
        ];
    }
}
