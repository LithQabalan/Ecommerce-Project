import http from 'k6/http';
import { check, sleep } from 'k6';

export const options = {
  stages: [
    { duration: '20s', target: 100 }, 
    { duration: '40s', target: 500 }, 
    { duration: '30s', target: 500 }, 
    { duration: '20s', target: 0 },   
  ],
  thresholds: {
    http_req_failed: ['rate<0.05'], 
  },
};

export default function () {
 const url = 'http://host.docker.internal:8000/api/v1/orders';
  
  const payload = JSON.stringify({
    shipping_address: {
      city: "دمشق",
      street: "شارع الثورة، بناء رقم 5",
      phone: "+963912345678"
    },
    items: [
      {
        product_id: 1,
        quantity: 1
      }
    ]
  });

  const params = {
    headers: {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      'Authorization':'Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vbG9jYWxob3N0OjgwMDAvYXBpL3YxL3VzZXJzL2xvZ2luIiwiaWF0IjoxNzk1NjYyODMzLCJleHAiOjE3OTYyNjc2MzMsIm5iZiI6MTc5NTY2MjgzMywianRpIjoiM3VDZmZPenZsYkdQZHViaiIsInN1YiI6IjIiLCJwcnYiOiIwMGJlYzAxMGMxM2IwMTg2NTQwZWE5NmIyN2MxZGMxMDhiNThkMjQwIiwicm9sZSI6ImN1c3RvbWVyIn0.FGF2zGtJT71MgG37IWELimEPZpJWSWIhTg8frAL3H00'
    },
  };

  const res = http.post(url, payload, params);

  // اطبع الاستجابة إذا لم تكن 201 أو 422 لتعرف السبب الفعلي (مثل 500 أو غيره)
  if (res.status !== 201 && res.status !== 422) {
    console.log(`❌ Status: ${res.status} | Body: ${res.body}`);
  }

  check(res, {
    'status is 201 or 422': (r) => r.status === 201 || r.status === 422,
  });

  sleep(1);
}