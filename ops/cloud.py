"""Laravel Cloud rollout utility. All infrastructure operations print a plan unless --apply is specified."""
import argparse, os, shlex, subprocess, sys, json, datetime

def cloud(*args):
    return json.loads(subprocess.check_output(['cloud',*args,'--json','-n']))

def need(name):
    v=os.environ.get(name)
    if not v:sys.exit('Missing '+name)
    return v

def status(cents,budget):
    if budget<=0 or cents<0: raise ValueError('Invalid budget or spend')
    pct=cents/budget
    print(f'Environment usage {pct:.1f}% of target. Excludes unallocated organization charges.')
    return 2 if pct>=80 else 1 if pct>=50 else 0

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument('action',choices=['budget','app','database','recover','reports','standby'])
    parser.add_argument('--apply',action='store_true')
    args=parser.parse_args()
    if args.action=='budget':
        usage=cloud('usage','--environment',need('CLOUD_ENVIRONMENT'))
        if str(usage['currency']).upper()!='USD':sys.exit('USD required')
        sys.exit(status(usage['environmentUsageTotalCostCents'],float(need('MONTHLY_BUDGET_USD'))))
    if args.action=='app':
        cmd=['instance:update',need('CLOUD_INSTANCE'),'--scaling-type=auto','--min-replicas=1','--max-replicas=3','--scaling-cpu-threshold-percentage=65','--scaling-memory-threshold-percentage=75']
    elif args.action=='database':
        cluster=need('CLOUD_DATABASE')
        if args.apply:
            db=cloud('database-cluster:get',cluster)
            if db['type']!='neon_serverless_postgres' or len(db['schemas'])!=1:sys.exit('Use a dedicated Serverless Postgres cluster. Shared cluster unchanged.')
            config=db['config']
            if config['cu_max']>1 or config['cu_min']>.25 or config['retention_days']>7:sys.exit('Existing configuration exceeds this preset')
        cmd=['database-cluster:update',cluster,'--cu-min=0.25','--cu-max=1','--retention-days=7']
    elif args.action=='recover':
        ts=need('RECOVERY_UTC')
        if not ts.endswith('Z'):sys.exit('Supply a UTC time ending in Z')
        datetime.datetime.fromisoformat(ts.replace('Z','+00:00'))
        cmd=['database-restore:create',need('CLOUD_DATABASE'),need('NEW_RESTORE_NAME'),'--point-in-time',ts]
    elif args.action=='reports':
        cmd=['database-cluster:create','--name=nenes-reports','--region',need('REPORT_REGION'),'--type=neon_serverless_postgres','--cu-min=0.25','--cu-max=1','--retention-days=7']
    else:
        cmd=['application:create','--region',need('STANDBY_REGION'),'--source-provider=github','--repository=TayoAki/NeNes_Little_Big_Dramas','--name=nenes-standby']
    print(shlex.join(['cloud',*cmd]))
    if args.apply:subprocess.run(['cloud',*cmd],check=True)
if __name__=='__main__':main()
